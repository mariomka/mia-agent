<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import ChatInput from '@/components/ChatInput.vue'
import ChatMessage from '@/components/ChatMessage.vue'
import { useChatStore } from '@/stores/useChatStore'
import type { ChatMessage as ChatMessageData, MessageSender } from '@/types/chat'

interface MessageGroup {
  sender: MessageSender
  messages: ChatMessageData[]
}

const store = useChatStore()
const { messages, isLoading, isWaitingForReply, isInterviewEnded } = storeToRefs(store)

const chatMessagesContainer = ref<HTMLElement | null>(null)

onMounted(() => {
  store.initializeSession()
  scrollToBottom()
})

const handleSendMessage = (messageText: string) => {
  store.sendMessage(messageText)
}

const handleRetryMessage = (messageId: string) => {
  store.retryFailedMessage(messageId)
}

const scrollToBottom = async () => {
  await nextTick()
  const container = chatMessagesContainer.value

  if (container) {
    container.scrollTop = container.scrollHeight
  }
}

const PARAGRAPH_BREAK = /\n\s*\n/

function toBubbles(message: ChatMessageData): ChatMessageData[] {
  if (message.sender !== 'ai') {
    return [message]
  }

  return message.text
    .split(PARAGRAPH_BREAK)
    .map(paragraph => paragraph.trim())
    .filter(paragraph => paragraph !== '')
    .map((paragraph, index) => ({ ...message, id: `${message.id}_${index}`, text: paragraph }))
}

const groupedMessages = computed(() => {
  const groups: MessageGroup[] = []

  for (const message of messages.value.flatMap(toBubbles)) {
    const currentGroup = groups.at(-1)

    if (currentGroup?.sender === message.sender) {
      currentGroup.messages.push(message)
    } else {
      groups.push({ sender: message.sender, messages: [message] })
    }
  }

  return groups
})

watch(
  messages,
  () => {
    scrollToBottom()
  },
  { deep: true },
)
</script>

<template>
  <div class="flex h-full flex-col overflow-hidden">
    <!-- Chat messages container (full width with scroll) -->
    <div ref="chatMessagesContainer" class="w-full flex-1 overflow-y-auto" aria-live="polite" aria-atomic="false">
      <!-- Centered content container with flex to push content to bottom -->
      <div class="mx-auto flex min-h-full max-w-[800px] flex-col justify-end p-4 pb-8 sm:p-6">
        <div class="space-y-3">
          <!-- Group messages by sender -->
          <div v-for="(group, groupIndex) in groupedMessages" :key="groupIndex" class="mb-3">
            <!-- Messages in a group have reduced spacing between them -->
            <div
              v-for="(message, messageIndex) in group.messages"
              :key="message.id"
              :class="{ 'mt-0.5': messageIndex > 0 }"
            >
              <ChatMessage :message="message" @retry="handleRetryMessage" />
            </div>
          </div>

          <div v-if="isInterviewEnded" class="pt-4">
            <div class="flex items-center justify-center">
              <div class="flex items-center justify-center rounded-md border border-green-200 bg-green-50 p-3">
                <svg
                  xmlns="http://www.w3.org/2000/svg"
                  class="mx-auto mr-3 h-6 w-6 text-green-500"
                  fill="none"
                  viewBox="0 0 24 24"
                  stroke="currentColor"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <h2 class="text-lg font-medium text-gray-900">{{ $t('chat.interview_complete') }}</h2>
              </div>
            </div>
          </div>

          <div v-if="isWaitingForReply" class="flex justify-start">
            <div class="rounded-2xl border border-indigo-100/30 bg-white/80 px-4 py-3 shadow-xs backdrop-blur-sm">
              <div class="flex items-center space-x-2">
                <div class="typing-indicator">
                  <span class="dot dot-1"></span>
                  <span class="dot dot-2"></span>
                  <span class="dot dot-3"></span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <ChatInput
      v-if="!isInterviewEnded"
      @send-message="handleSendMessage"
      :is-loading="isLoading"
      :transcribe="store.transcribe"
    />
  </div>
</template>

<style scoped>
.typing-indicator {
  display: flex;
  align-items: center;
  gap: 4px;
}

.dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background-color: #818cf8; /* indigo-400 */
  animation:
    wave 1.3s linear infinite,
    colorChange 3s infinite alternate;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.dot-1 {
  animation-delay:
    -0.9s,
    -0.3s;
}

.dot-2 {
  animation-delay:
    -0.7s,
    -0.6s;
}

.dot-3 {
  animation-delay:
    -0.5s,
    -0.9s;
}

@keyframes wave {
  0%,
  60%,
  100% {
    transform: initial;
  }
  30% {
    transform: translateY(-8px); /* Adjust vertical distance */
  }
}

@keyframes colorChange {
  0% {
    background-color: #818cf8; /* indigo-400 */
  }
  50% {
    background-color: #a78bfa; /* purple-400 */
  }
  100% {
    background-color: #818cf8; /* back to indigo-400 */
  }
}
</style>
