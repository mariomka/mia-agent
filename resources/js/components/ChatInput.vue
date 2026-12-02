<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

const props = withDefaults(defineProps<{ isLoading?: boolean }>(), {
  isLoading: false,
})

const emit = defineEmits<{
  sendMessage: [text: string]
}>()

const messageText = ref('')
const textareaRef = ref<HTMLTextAreaElement | null>(null)
const isFocused = ref(false)
const MAX_CHARS = 200
const MAX_ROWS = 5

const sendMessage = () => {
  const textToSend = messageText.value.trim()

  if (textToSend && !props.isLoading) {
    emit('sendMessage', textToSend)
    messageText.value = ''

    if (textareaRef.value) {
      textareaRef.value.rows = 1
      textareaRef.value.focus()
    }
  }
}

const handleKeydown = (event: KeyboardEvent) => {
  if (event.key === 'Enter' && !event.shiftKey) {
    event.preventDefault()

    if (!props.isLoading) {
      sendMessage()
    }
  }
}

const handleInput = (event: Event) => {
  const textarea = event.target as HTMLTextAreaElement

  if (textarea.value.length > MAX_CHARS) {
    textarea.value = textarea.value.substring(0, MAX_CHARS)
    messageText.value = textarea.value
  }

  textarea.rows = 1
  const lines = textarea.value.split('\n').length
  textarea.rows = Math.min(lines, MAX_ROWS)
}

const remainingChars = computed(() => MAX_CHARS - messageText.value.length)
const charCounterClass = computed(() => {
  if (remainingChars.value <= 20) {
    return 'text-red-500'
  }

  if (remainingChars.value <= 50) {
    return 'text-amber-500'
  }

  return 'text-gray-400'
})

onMounted(() => {
  if (textareaRef.value) {
    textareaRef.value.focus()
  }
})

const handleFocus = () => {
  isFocused.value = true
}

const handleBlur = () => {
  isFocused.value = false
}

const sendButtonClass = computed(() => {
  const baseClasses =
    'p-3 rounded-full focus:outline-none focus:ring-2 focus:ring-offset-1 disabled:opacity-40 disabled:cursor-not-allowed transition-all duration-200 ease-in-out shrink-0'

  if (!messageText.value.trim() || props.isLoading) {
    return `${baseClasses} text-gray-400 bg-gray-100`
  }

  return `${baseClasses} text-white bg-indigo-600 hover:bg-indigo-700 shadow-md hover:shadow-lg`
})
</script>

<template>
  <!-- Modern glass morphism input container -->
  <div
    class="border-t border-indigo-100/50 bg-gradient-to-r from-indigo-50/80 to-purple-50/80 shadow-xs backdrop-blur-md"
  >
    <div class="mx-auto flex max-w-[800px] flex-col px-4 py-3 sm:px-6">
      <!-- Input area with glass effect -->
      <div
        class="flex items-center space-x-2 rounded-2xl border border-indigo-100/50 bg-white/70 px-4 py-2 shadow-xs backdrop-blur-sm transition-all duration-300 ease-in-out"
        :class="{ 'border-indigo-300/70 shadow-md ring-1 ring-indigo-300/30': isFocused }"
      >
        <textarea
          ref="textareaRef"
          v-model="messageText"
          @keydown="handleKeydown"
          @input="handleInput"
          @focus="handleFocus"
          @blur="handleBlur"
          class="flex-1 resize-none rounded-lg border-none bg-transparent px-1 py-2 text-base transition duration-150 ease-in-out focus:outline-none"
          :placeholder="$t('chat.placeholder')"
          rows="1"
          style="min-height: 40px; max-height: 120px"
          :aria-label="$t('chat.message_input_label')"
          autofocus
          maxlength="200"
        ></textarea>

        <button
          @click="sendMessage"
          :disabled="!messageText.trim() || props.isLoading"
          :class="sendButtonClass"
          :aria-label="$t('chat.send_button')"
        >
          <svg
            xmlns="http://www.w3.org/2000/svg"
            fill="none"
            viewBox="0 0 24 24"
            stroke-width="1.5"
            stroke="currentColor"
            class="h-5 w-5"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"
            />
          </svg>
        </button>
      </div>

      <!-- Character counter and loading state -->
      <div class="mt-1 flex items-center justify-between px-2">
        <div :class="['text-xs transition-all', charCounterClass]">
          {{ remainingChars }} {{ $t('chat.characters_remaining') }}
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
textarea {
  scrollbar-width: thin; /* For Firefox */
  scrollbar-color: #9ca3af #f3f4f6; /* For Firefox - thumb and track */
}

/* For Chrome, Edge, and Safari */
textarea::-webkit-scrollbar {
  width: 6px;
}

textarea::-webkit-scrollbar-track {
  background: transparent; /* Transparent track */
  border-radius: 3px;
}

textarea::-webkit-scrollbar-thumb {
  background-color: #9ca3af; /* Medium grey thumb */
  border-radius: 3px;
  border: 1px solid #f3f4f6; /* Optional: creates padding around thumb */
}

/* Improved focus state */
textarea:focus {
  outline: none;
  box-shadow: none;
}

/* Animation for send button */
button {
  transform: scale(1);
  transition: transform 0.2s ease;
}

button:not(:disabled):hover {
  transform: scale(1.05);
}

button:not(:disabled):active {
  transform: scale(0.95);
}
</style>
