export type MessageSender = 'ai' | 'user'

export type MessageStatus = 'sending' | 'sent' | 'error'

export interface ChatMessage {
  id: string
  sender: MessageSender
  text: string
  status: MessageStatus
  error?: string
}

export type ChatStreamEvent =
  | { type: 'message'; text: string }
  | { type: 'delta'; text: string }
  | { type: 'done' }
  | { type: 'finished' }
  | { type: 'error' }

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
