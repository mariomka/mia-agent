import type { ChatErrorResponse, ChatStreamEvent } from '@/types/chat'

const CHAT_URL = '/chat'
const TRANSCRIPTION_URL = '/chat/transcription'
const EVENT_SEPARATOR = '\n\n'
const DATA_PREFIX = 'data: '
const TERMINAL_EVENTS = new Set<ChatStreamEvent['type']>(['done', 'finished', 'error'])
const INCOMPLETE_STREAM = 'The reply could not be completed.'

export class ChatRequestError extends Error {
  constructor(
    message: string,
    readonly finished: boolean,
  ) {
    super(message)
    this.name = 'ChatRequestError'
  }
}

function xsrfToken(): string {
  const cookie = document.cookie.split('; ').find(entry => entry.startsWith('XSRF-TOKEN='))

  return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : ''
}

async function errorFrom(response: Response): Promise<ChatRequestError> {
  const body = (await response.json().catch(() => ({}))) as ChatErrorResponse

  return new ChatRequestError(body.error ?? `API Error: ${response.status}`, Boolean(body.finished))
}

function parseEvent(rawEvent: string): ChatStreamEvent | null {
  const data = rawEvent
    .split('\n')
    .filter(line => line.startsWith(DATA_PREFIX))
    .map(line => line.slice(DATA_PREFIX.length))
    .join('\n')

  return data ? (JSON.parse(data) as ChatStreamEvent) : null
}

export async function streamChat(
  payload: { sessionId: string; interviewId: string; chatInput?: string },
  onEvent: (event: ChatStreamEvent) => void,
): Promise<void> {
  const response = await fetch(CHAT_URL, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json, text/event-stream',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': xsrfToken(),
    },
    body: JSON.stringify(payload),
  })

  if (!response.ok || !response.body) {
    throw await errorFrom(response)
  }

  const reader = response.body.pipeThrough(new TextDecoderStream()).getReader()
  let buffer = ''
  let hasTerminalEvent = false

  const handleEvent = (event: ChatStreamEvent) => {
    hasTerminalEvent ||= TERMINAL_EVENTS.has(event.type)
    onEvent(event)
  }

  for (;;) {
    const { done, value } = await reader.read()

    if (done) {
      break
    }

    buffer += value
    const rawEvents = buffer.split(EVENT_SEPARATOR)
    buffer = rawEvents.pop() ?? ''

    for (const rawEvent of rawEvents) {
      const event = parseEvent(rawEvent)

      if (event) {
        handleEvent(event)
      }

      // The server keeps the connection open while it summarizes the interview; the turn is already over.
      const isFinished = event?.type === 'finished'

      if (isFinished) {
        await reader.cancel()

        return
      }
    }
  }

  const trailingEvent = parseEvent(buffer)

  if (trailingEvent) {
    handleEvent(trailingEvent)
  }

  // A server failure after the reply streamed can cut the stream off without an error event.
  if (!hasTerminalEvent) {
    throw new ChatRequestError(INCOMPLETE_STREAM, false)
  }
}

export async function transcribeAudio(
  payload: { sessionId: string; interviewId: string },
  audio: Blob,
): Promise<string> {
  const body = new FormData()
  body.append('sessionId', payload.sessionId)
  body.append('interviewId', payload.interviewId)
  body.append('audio', audio, 'recording')

  const response = await fetch(TRANSCRIPTION_URL, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': xsrfToken(),
    },
    body,
  })

  if (!response.ok) {
    throw await errorFrom(response)
  }

  const { text } = (await response.json()) as { text: string }

  return text
}
