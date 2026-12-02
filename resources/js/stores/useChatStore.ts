import { usePage } from '@inertiajs/vue3'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { ChatRequestError, streamChat, transcribeAudio } from '@/services/apiService'
import type { ChatMessage, ChatPageProps, ChatStreamEvent } from '@/types/chat'

type MessagePatch = Partial<Omit<ChatMessage, 'id'>>

const STREAM_FAILED = 'The reply could not be completed.'

export const useChatStore = defineStore('chat', () => {
  const page = usePage<ChatPageProps>()
  const interviewId = ref<string | undefined>(page.props.interview?.id)
  const sessionId = ref<string | null>(page.props.sessionId || null)

  const messages = ref<ChatMessage[]>(page.props.messages || [])
  const isLoading = ref(false)
  const isInterviewEnded = ref(page.props.is_finished || false)
  const error = ref<string | null>(null)
  const streamingMessageId = ref<string | null>(null)

  const isWaitingForReply = computed(
    () => isLoading.value && streamingMessageId.value === null && !isInterviewEnded.value,
  )

  let messageSequence = 0

  function nextMessageId() {
    messageSequence += 1

    return `${sessionId.value}_${Date.now()}_${messageSequence}`
  }

  function findMessageIndexById(id: string) {
    return messages.value.findIndex(m => m.id === id)
  }

  function updateMessage(id: string, patch: MessagePatch) {
    const index = findMessageIndexById(id)
    const existing = messages.value[index]

    if (existing) {
      messages.value[index] = { ...existing, ...patch }
    }
  }

  function removeMessage(id: string) {
    const index = findMessageIndexById(id)

    if (index !== -1) {
      messages.value.splice(index, 1)
    }
  }

  function pushAiMessage(text: string) {
    const id = nextMessageId()
    messages.value.push({ id, sender: 'ai', text, status: 'sent' })

    return id
  }

  function handleStreamEvent(event: ChatStreamEvent) {
    switch (event.type) {
      case 'message':
        streamingMessageId.value = null
        pushAiMessage(event.text)
        break
      case 'delta': {
        const current = streamingMessageId.value ? messages.value[findMessageIndexById(streamingMessageId.value)] : null

        if (current) {
          current.text += event.text
        } else {
          streamingMessageId.value = pushAiMessage(event.text)
        }

        break
      }
      case 'finished':
        isInterviewEnded.value = true
        break
      case 'error':
        throw new Error(STREAM_FAILED)
    }
  }

  async function runTurn(userMessageId: string | null, chatInput?: string) {
    if (!sessionId.value || !interviewId.value) {
      return
    }

    isLoading.value = true
    error.value = null
    streamingMessageId.value = null

    try {
      await streamChat({ sessionId: sessionId.value, interviewId: interviewId.value, chatInput }, handleStreamEvent)

      if (userMessageId) {
        updateMessage(userMessageId, { status: 'sent' })
      }
    } catch (err) {
      if (streamingMessageId.value) {
        removeMessage(streamingMessageId.value)
      }

      const message = err instanceof Error && err.message ? err.message : STREAM_FAILED

      if (userMessageId) {
        updateMessage(userMessageId, { status: 'error', error: message })
      } else {
        error.value = message
      }

      if (err instanceof ChatRequestError && err.finished) {
        isInterviewEnded.value = true
      }
    } finally {
      streamingMessageId.value = null
      isLoading.value = false
    }
  }

  function initializeSession() {
    error.value = null

    if (isInterviewEnded.value) {
      return
    }

    const hasNoMessages = messages.value.length === 0

    if (hasNoMessages) {
      return runTurn(null)
    }
  }

  async function sendMessage(messageText: string) {
    const canSend = !isInterviewEnded.value && !isLoading.value

    if (!canSend) {
      return
    }

    const userMessageId = nextMessageId()
    messages.value.push({ id: userMessageId, sender: 'user', text: messageText, status: 'sending' })

    await runTurn(userMessageId, messageText)
  }

  async function retryFailedMessage(messageId: string) {
    const messageToRetry = messages.value[findMessageIndexById(messageId)]
    const canRetry =
      !isInterviewEnded.value &&
      !isLoading.value &&
      messageToRetry?.sender === 'user' &&
      messageToRetry.status === 'error'

    if (!canRetry) {
      return
    }

    updateMessage(messageId, { status: 'sending', error: undefined })
    messages.value.splice(findMessageIndexById(messageId) + 1)

    await runTurn(messageId, messageToRetry.text)
  }

  async function transcribe(audio: Blob): Promise<string> {
    if (!sessionId.value || !interviewId.value) {
      return ''
    }

    try {
      return await transcribeAudio({ sessionId: sessionId.value, interviewId: interviewId.value }, audio)
    } catch (err) {
      if (err instanceof ChatRequestError && err.finished) {
        isInterviewEnded.value = true
      }

      throw err
    }
  }

  return {
    sessionId,
    interviewId,
    messages,
    isLoading,
    isWaitingForReply,
    isInterviewEnded,
    error,
    initializeSession,
    sendMessage,
    retryFailedMessage,
    transcribe,
  }
})
