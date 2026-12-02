<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import type { ChatMessage } from '@/types/chat'

const props = defineProps<{
  message: ChatMessage
}>()

const emit = defineEmits<{
  retry: [messageId: string]
}>()

const isVisible = ref(false)

onMounted(() => {
  setTimeout(() => {
    isVisible.value = true
  }, 50)
})

const alignmentClass = computed(() => (props.message.sender === 'ai' ? 'justify-start' : 'justify-end'))

const isError = computed(() => props.message.status === 'error')

const bubbleClass = computed(() => {
  if (isError.value) {
    return 'bg-red-50/90 backdrop-blur-sm border border-red-200 text-red-700 shadow-xs'
  }

  return props.message.sender === 'ai'
    ? 'bg-purple-50/90 backdrop-blur-sm border border-purple-100 text-gray-800 shadow-xs'
    : 'bg-indigo-50/90 backdrop-blur-sm border border-indigo-100 text-indigo-900 shadow-xs'
})

const roundedCornerClass = computed(() =>
  props.message.sender === 'ai'
    ? 'rounded-t-2xl rounded-br-2xl rounded-bl-sm'
    : 'rounded-t-2xl rounded-br-sm rounded-bl-2xl',
)

const animationClass = computed(() => {
  const baseAnimation = isVisible.value ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-3'
  const slideDirection = props.message.sender === 'ai' ? 'animate-slide-in-from-left' : 'animate-slide-in-from-right'

  return `${baseAnimation} ${isVisible.value ? slideDirection : ''}`
})

const handleRetry = () => {
  emit('retry', props.message.id)
}
</script>

<template>
  <div :class="['mb-3 flex w-full', alignmentClass]">
    <!-- Using Tailwind for animation -->
    <div
      :class="[
        'group relative max-w-xs px-4 py-3 text-base sm:max-w-md sm:text-lg lg:max-w-lg',
        'transform transition-all duration-300 ease-out',
        bubbleClass,
        roundedCornerClass,
        animationClass,
      ]"
    >
      <p class="leading-relaxed font-normal whitespace-pre-wrap">{{ message.text }}</p>

      <!-- Error Indicator & Retry Button -->
      <div v-if="isError" class="mt-2 border-t border-red-200 pt-1">
        <p class="mb-1 text-xs text-red-600 italic">{{ $t('chat.message_failed_to_send') }}</p>
        <button
          @click="handleRetry"
          class="rounded-full py-0.5 text-xs font-medium text-indigo-600 transition-all duration-200 hover:text-indigo-800 focus:ring-2 focus:ring-indigo-300 focus:outline-none"
        >
          {{ $t('chat.retry') }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Styles for ChatMessage component */
.whitespace-pre-wrap {
  white-space: pre-wrap; /* Ensures newlines in messages are displayed */
}

@keyframes slide-in-from-left {
  0% {
    transform: translateX(-10px);
    opacity: 0;
  }
  100% {
    transform: translateX(0);
    opacity: 1;
  }
}

@keyframes slide-in-from-right {
  0% {
    transform: translateX(10px);
    opacity: 0;
  }
  100% {
    transform: translateX(0);
    opacity: 1;
  }
}

.animate-slide-in-from-left {
  animation: slide-in-from-left 0.3s ease-out;
}

.animate-slide-in-from-right {
  animation: slide-in-from-right 0.3s ease-out;
}
</style>
