import axios from 'axios'
import type { ChatResponse } from '@/types/chat'

const CHAT_URL = '/chat'
const INVALID_RESPONSE_STRUCTURE = 'Received invalid response structure from API.'

async function postChat(payload: {
    sessionId: string
    interviewId: string
    chatInput?: string
}): Promise<ChatResponse> {
    try {
        const response = await axios.post<ChatResponse | undefined>(CHAT_URL, payload)

        if (!response.data || typeof response.data.output !== 'object') {
            throw new Error(INVALID_RESPONSE_STRUCTURE)
        }

        if (response.data.output.messages && !Array.isArray(response.data.output.messages)) {
            throw new Error('Received invalid messages format from API. Expected an array.')
        }

        return response.data
    } catch (error) {
        if (axios.isAxiosError(error)) {
            const statusText = error.response?.status || 'Network Error'

            throw new Error(`API Error: ${statusText} - ${error.message}`)
        }

        const isInvalidStructureError = error instanceof Error && error.message === INVALID_RESPONSE_STRUCTURE

        if (isInvalidStructureError) {
            throw error
        }

        throw new Error('An unexpected error occurred while processing the API response.')
    }
}

export async function sendChatMessage(
    sessionId: string | null,
    chatInput: string,
    interviewId: string | null | undefined,
): Promise<ChatResponse> {
    if (!sessionId || !interviewId) {
        throw new Error('Session ID and interview ID are required.')
    }

    return postChat({ sessionId, chatInput, interviewId })
}

export async function initializeChat(
    sessionId: string | null,
    interviewId: string | null | undefined,
): Promise<ChatResponse> {
    if (!sessionId || !interviewId) {
        throw new Error('Session ID and interview ID are required.')
    }

    return postChat({ sessionId, interviewId })
}
