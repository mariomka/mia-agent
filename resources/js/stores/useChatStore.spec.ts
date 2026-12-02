import { usePage } from '@inertiajs/vue3'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ChatRequestError, streamChat } from '@/services/apiService'
import type { ChatMessage, ChatStreamEvent } from '@/types/chat'
import { useChatStore } from './useChatStore'

vi.mock('@/services/apiService', async importOriginal => ({
  ...(await importOriginal<typeof import('@/services/apiService')>()),
  streamChat: vi.fn(),
}))

vi.mock('@inertiajs/vue3', () => ({ usePage: vi.fn() }))

function mockPage(messages: ChatMessage[] = [], isFinished = false) {
  vi.mocked(usePage).mockReturnValue({
    props: { interview: { id: 'interview-1' }, sessionId: 'session-1', messages, is_finished: isFinished },
  } as unknown as ReturnType<typeof usePage>)
}

function streamEvents(...events: ChatStreamEvent[]) {
  vi.mocked(streamChat).mockImplementationOnce(async (_payload, onEvent) => {
    events.forEach(onEvent)
  })
}

const aiGreeting: ChatMessage = { id: 'm1', sender: 'ai', text: 'Hi', status: 'sent' }

describe('chat store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
    mockPage()
  })

  it('starts the interview when there are no messages', async () => {
    streamEvents(
      { type: 'message', text: 'Welcome' },
      { type: 'delta', text: 'First ' },
      { type: 'delta', text: 'question?' },
    )
    const store = useChatStore()

    await store.initializeSession()

    expect(streamChat).toHaveBeenCalledWith(
      { sessionId: 'session-1', interviewId: 'interview-1', chatInput: undefined },
      expect.any(Function),
    )
    expect(store.messages.map(m => [m.sender, m.text])).toEqual([
      ['ai', 'Welcome'],
      ['ai', 'First question?'],
    ])
    expect(store.isLoading).toBe(false)
  })

  it('does not start again when messages already exist or the interview ended', async () => {
    mockPage([aiGreeting])
    await useChatStore().initializeSession()

    setActivePinia(createPinia())
    mockPage([], true)
    await useChatStore().initializeSession()

    expect(streamChat).not.toHaveBeenCalled()
  })

  it('sends a message and streams the reply into one bubble', async () => {
    mockPage([aiGreeting])
    streamEvents({ type: 'delta', text: 'Thanks, ' }, { type: 'delta', text: 'next?' })
    const store = useChatStore()

    await store.sendMessage('Answer')

    expect(store.messages.slice(1).map(m => [m.sender, m.text, m.status])).toEqual([
      ['user', 'Answer', 'sent'],
      ['ai', 'Thanks, next?', 'sent'],
    ])
  })

  it('shows the typing indicator only until the first delta arrives', async () => {
    const store = useChatStore()
    const indicatorStates: boolean[] = []
    vi.mocked(streamChat).mockImplementationOnce(async (_payload, onEvent) => {
      indicatorStates.push(store.isWaitingForReply)
      onEvent({ type: 'delta', text: 'Hi' })
      indicatorStates.push(store.isWaitingForReply)
    })

    await store.sendMessage('Hello')

    expect(indicatorStates).toEqual([true, false])
  })

  it('hides the typing indicator as soon as the interview finishes, before the stream closes', async () => {
    const store = useChatStore()
    let indicatorAfterFinished: boolean | undefined
    vi.mocked(streamChat).mockImplementationOnce(async (_payload, onEvent) => {
      onEvent({ type: 'message', text: 'Bye!' })
      onEvent({ type: 'finished' })
      indicatorAfterFinished = store.isWaitingForReply
    })

    await store.sendMessage('Done')

    expect(indicatorAfterFinished).toBe(false)
  })

  it('ends the interview on the finished event', async () => {
    streamEvents({ type: 'delta', text: 'Bye' }, { type: 'finished' })
    const store = useChatStore()

    await store.sendMessage('Done')

    expect(store.isInterviewEnded).toBe(true)
  })

  it('drops the partial reply and marks the message as failed on a stream error', async () => {
    mockPage([aiGreeting])
    streamEvents({ type: 'delta', text: 'Half' }, { type: 'error' })
    const store = useChatStore()

    await store.sendMessage('Answer')

    expect(store.messages).toHaveLength(2)
    expect(store.messages[1]).toMatchObject({ sender: 'user', status: 'error' })
    expect(store.isInterviewEnded).toBe(false)
  })

  it('ends the interview when the server says it is finished', async () => {
    vi.mocked(streamChat).mockRejectedValueOnce(new ChatRequestError('Already completed', true))
    const store = useChatStore()

    await store.sendMessage('Answer')

    expect(store.messages.at(-1)).toMatchObject({ status: 'error', error: 'Already completed' })
    expect(store.isInterviewEnded).toBe(true)
  })

  it('ignores new messages while a reply is loading', async () => {
    let finishStream = () => {}
    vi.mocked(streamChat).mockImplementationOnce(() => new Promise<void>(resolve => (finishStream = resolve)))
    const store = useChatStore()

    const pending = store.sendMessage('First')
    await store.sendMessage('Second')
    finishStream()
    await pending

    expect(streamChat).toHaveBeenCalledTimes(1)
    expect(store.messages.map(m => m.text)).toEqual(['First'])
  })

  it('retries a failed message and replaces what followed it', async () => {
    mockPage([aiGreeting, { id: 'm2', sender: 'user', text: 'Answer', status: 'error' }])
    streamEvents({ type: 'delta', text: 'Got it' })
    const store = useChatStore()

    await store.retryFailedMessage('m2')

    expect(streamChat).toHaveBeenCalledWith(expect.objectContaining({ chatInput: 'Answer' }), expect.any(Function))
    expect(store.messages.map(m => [m.text, m.status])).toEqual([
      ['Hi', 'sent'],
      ['Answer', 'sent'],
      ['Got it', 'sent'],
    ])
  })

  it('does not retry messages that did not fail', async () => {
    mockPage([aiGreeting, { id: 'm2', sender: 'user', text: 'Answer', status: 'sent' }])

    await useChatStore().retryFailedMessage('m2')

    expect(streamChat).not.toHaveBeenCalled()
  })
})
