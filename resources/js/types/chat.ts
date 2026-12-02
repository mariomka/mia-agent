export type MessageSender = 'ai' | 'user'

export type MessageStatus = 'sending' | 'sent' | 'error'

export interface ChatMessage {
    id: string
    sender: MessageSender
    text: string
    status: MessageStatus
    error?: string
}

export interface ChatOutput {
    messages?: string[]
    message?: string
    finished?: boolean
    final_output?: unknown
}

export interface ChatResponse {
    output?: ChatOutput
    error?: string
    finished?: boolean
}

export interface ChatErrorResponse {
    error?: string
    finished?: boolean
}

export interface Interview {
    id: string
    name: string
    agent_name: string
    language: string
}

export interface ChatPageProps {
    [key: string]: unknown
    interview: Interview
    sessionId: string
    messages: ChatMessage[]
    is_finished: boolean
}
