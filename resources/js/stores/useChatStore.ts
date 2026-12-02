import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import type { AxiosError } from 'axios'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { initializeChat, sendChatMessage } from '@/services/apiService'
import type { ChatErrorResponse, ChatMessage, ChatOutput, ChatPageProps } from '@/types/chat'

type MessagePatch = Partial<Omit<ChatMessage, 'id'>>

function isFinishedSessionError(err: unknown): err is AxiosError<ChatErrorResponse> & {
    response: { data: ChatErrorResponse }
} {
    return (
        axios.isAxiosError<ChatErrorResponse>(err) &&
        err.response?.status === 400 &&
        Boolean(err.response.data.finished)
    )
}

function errorMessageOf(err: unknown, fallback: string): string {
    const message = err instanceof Error ? err.message : ''

    return message || fallback
}

export const useChatStore = defineStore('chat', () => {
    const page = usePage<ChatPageProps>()
    const interviewId = ref<string | undefined>(page.props.interview?.id)
    const sessionId = ref<string | null>(page.props.sessionId || null)

    const messages = ref<ChatMessage[]>(page.props.messages || [])
    const isLoading = ref(false)
    const isInterviewEnded = ref(page.props.is_finished || false)
    const finalOutput = ref<unknown>(null)
    const error = ref<string | null>(null)

    function initializeSession() {
        isLoading.value = false
        error.value = null

        if (isInterviewEnded.value) {
            console.log('Session is already finished, skipping initialization')

            return
        }

        const lastMessage = messages.value.at(-1)

        if (!lastMessage) {
            fetchInitialAIMessage()
        } else if (lastMessage.sender === 'user') {
            retryFailedMessage(lastMessage.id, { force: true })
        }
    }

    function findMessageIndexById(id: string) {
        return messages.value.findIndex(m => m.id === id)
    }

    function upsertMessage(message: ChatMessage) {
        const index = findMessageIndexById(message.id)
        const existing = messages.value[index]

        if (existing) {
            messages.value[index] = { ...existing, ...message }
        } else {
            messages.value.push(message)
        }
    }

    function updateMessage(id: string, patch: MessagePatch) {
        const index = findMessageIndexById(id)
        const existing = messages.value[index]

        if (existing) {
            messages.value[index] = { ...existing, ...patch }
        }
    }

    function appendAiMessages(output: ChatOutput) {
        if (output.messages && Array.isArray(output.messages)) {
            output.messages.forEach((messageText, index) => {
                upsertMessage({
                    id: `${sessionId.value}_${Date.now()}_${index}`,
                    sender: 'ai',
                    text: messageText,
                    status: 'sent',
                })
            })
        } else if (output.message) {
            upsertMessage({
                id: `${sessionId.value}_${Date.now()}`,
                sender: 'ai',
                text: output.message,
                status: 'sent',
            })
        }
    }

    function hasEmptyMessages(output: ChatOutput) {
        return Boolean(output.messages && Array.isArray(output.messages) && output.messages.length === 0)
    }

    function finishOrContinue(output: ChatOutput) {
        if (output.final_output) {
            endInterview(output.final_output)
        } else if (output.finished) {
            endInterview()
        } else {
            isLoading.value = false
        }
    }

    async function fetchInitialAIMessage() {
        if (!sessionId.value || !interviewId.value || isInterviewEnded.value) {
            return
        }

        isLoading.value = true
        error.value = null

        try {
            const response = await initializeChat(sessionId.value, interviewId.value)

            if (response.error && response.finished) {
                endInterview()
                error.value = response.error

                return
            }

            if (response.output) {
                appendAiMessages(response.output)
            }

            if (response.output && response.output.finished) {
                endInterview()
            } else {
                isLoading.value = false
            }
        } catch (err) {
            if (isFinishedSessionError(err)) {
                endInterview()
            } else {
                error.value = errorMessageOf(err, 'An unknown error occurred during initialization.')
                isLoading.value = false
            }
        }
    }

    async function sendMessage(messageText: string) {
        if (!sessionId.value || !interviewId.value || isInterviewEnded.value || isLoading.value) {
            return
        }

        const userMessageId = `${sessionId.value}_${Date.now()}`
        upsertMessage({
            id: userMessageId,
            sender: 'user',
            text: messageText,
            status: 'sending',
            error: undefined,
        })
        isLoading.value = true
        error.value = null

        try {
            const response = await sendChatMessage(sessionId.value, messageText, interviewId.value)

            if (response.error && response.finished) {
                updateMessage(userMessageId, { status: 'error', error: response.error })
                endInterview()

                return
            }

            updateMessage(userMessageId, { status: 'sent' })

            if (!response.output) {
                updateMessage(userMessageId, { status: 'error' })
                isLoading.value = false

                return
            }

            if (hasEmptyMessages(response.output)) {
                updateMessage(userMessageId, { status: 'error' })
                isLoading.value = false

                return
            }

            appendAiMessages(response.output)
            finishOrContinue(response.output)
        } catch (err) {
            if (isFinishedSessionError(err)) {
                updateMessage(userMessageId, { status: 'error', error: err.response.data.error })
                endInterview()
            } else {
                updateMessage(userMessageId, {
                    status: 'error',
                    error: errorMessageOf(err, 'An unknown error occurred.'),
                })
                isLoading.value = false
            }
        }
    }

    async function retryFailedMessage(messageId: string, options: { force?: boolean } = {}) {
        if (isInterviewEnded.value) {
            return
        }

        const { force = false } = options
        const messageToRetry = messages.value[findMessageIndexById(messageId)]

        if (!messageToRetry) {
            return
        }

        const isRetryableStatus = messageToRetry.status === 'error' || messageToRetry.status === 'sending'

        if (messageToRetry.sender !== 'user' || (!force && !isRetryableStatus)) {
            return
        }

        updateMessage(messageId, { status: 'sending', error: undefined })
        isLoading.value = true
        error.value = null

        try {
            const response = await sendChatMessage(sessionId.value, messageToRetry.text, interviewId.value)

            if (response.error && response.finished) {
                updateMessage(messageId, { status: 'error', error: response.error })
                endInterview()

                return
            }

            updateMessage(messageId, { status: 'sent' })

            if (!response.output) {
                isLoading.value = false

                return
            }

            if (hasEmptyMessages(response.output)) {
                updateMessage(messageId, { status: 'error' })
                isLoading.value = false

                return
            }

            const nextIndex = findMessageIndexById(messageId) + 1

            while (messages.value[nextIndex]?.sender === 'ai') {
                messages.value.splice(nextIndex, 1)
            }

            appendAiMessages(response.output)
            finishOrContinue(response.output)
        } catch (err) {
            if (isFinishedSessionError(err)) {
                updateMessage(messageId, { status: 'error', error: err.response.data.error })
                endInterview()
            } else {
                updateMessage(messageId, {
                    status: 'error',
                    error: errorMessageOf(err, 'An unknown error occurred during retry.'),
                })
                isLoading.value = false
            }
        }
    }

    function endInterview(result?: unknown) {
        isInterviewEnded.value = true

        if (result) {
            finalOutput.value = result
        }

        isLoading.value = false
    }

    return {
        sessionId,
        interviewId,
        messages,
        isLoading,
        isInterviewEnded,
        finalOutput,
        error,
        initializeSession,
        sendMessage,
        retryFailedMessage,
        endInterview,
        fetchInitialAIMessage,
    }
})
