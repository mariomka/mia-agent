<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { isAudioRecordingSupported, useAudioRecorder } from '@/composables/useAudioRecorder'

const props = withDefaults(defineProps<{ isLoading?: boolean; transcribe?: (audio: Blob) => Promise<string> }>(), {
  isLoading: false,
  transcribe: undefined,
})

const emit = defineEmits<{
  sendMessage: [text: string]
}>()

const messageText = ref('')
const textareaRef = ref<HTMLTextAreaElement | null>(null)
const isFocused = ref(false)
const MAX_CHARS = 5000
const COUNTER_THRESHOLD = 500
const MAX_HEIGHT_PX = 200

const resizeTextarea = () => {
  const textarea = textareaRef.value

  if (!textarea) {
    return
  }

  textarea.style.height = 'auto'
  textarea.style.height = `${Math.min(textarea.scrollHeight, MAX_HEIGHT_PX)}px`
}

const sendMessage = () => {
  const textToSend = messageText.value.trim()

  if (textToSend && !props.isLoading) {
    emit('sendMessage', textToSend)
    messageText.value = ''

    nextTick(resizeTextarea)
    textareaRef.value?.focus()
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

const { t } = useI18n()
const isTranscribing = ref(false)
const voiceError = ref<string | null>(null)
const canDictate = props.transcribe !== undefined && isAudioRecordingSupported()

const insertTranscription = (text: string) => {
  const hasDraft = messageText.value.trim() !== ''
  const separator = hasDraft ? ' ' : ''

  messageText.value = `${messageText.value.trimEnd()}${separator}${text}`.slice(0, MAX_CHARS)
  nextTick(resizeTextarea)
  textareaRef.value?.focus()
}

const handleRecorded = async (audio: Blob) => {
  if (!props.transcribe) {
    return
  }

  isTranscribing.value = true

  try {
    insertTranscription(await props.transcribe(audio))
  } catch {
    voiceError.value = t('chat.transcription_failed')
  } finally {
    isTranscribing.value = false
  }
}

const recorder = useAudioRecorder(handleRecorded)

const toggleRecording = async () => {
  if (recorder.isRecording.value) {
    recorder.stop()

    return
  }

  voiceError.value = null

  try {
    await recorder.start()
  } catch {
    voiceError.value = t('chat.microphone_unavailable')
  }
}

const microphoneLabel = computed(() => {
  if (isTranscribing.value) {
    return t('chat.transcribing')
  }

  return recorder.isRecording.value ? t('chat.stop_recording') : t('chat.start_recording')
})

const microphoneButtonClass = computed(() => {
  const baseClasses =
    'p-3 rounded-full focus:outline-none focus:ring-2 focus:ring-offset-1 disabled:cursor-wait transition-all duration-200 ease-in-out shrink-0'

  if (recorder.isRecording.value) {
    return `${baseClasses} text-white bg-red-500 hover:bg-red-600 animate-pulse`
  }

  return `${baseClasses} text-indigo-600 hover:bg-indigo-100`
})

const remainingChars = computed(() => MAX_CHARS - messageText.value.length)
const isNearLimit = computed(() => remainingChars.value <= COUNTER_THRESHOLD)
const charCounterClass = computed(() => (remainingChars.value <= 100 ? 'text-red-500' : 'text-amber-500'))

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
        class="flex items-end space-x-2 rounded-2xl border border-indigo-100/50 bg-white/70 px-4 py-2 shadow-xs backdrop-blur-sm transition-all duration-300 ease-in-out"
        :class="{ 'border-indigo-300/70 shadow-md ring-1 ring-indigo-300/30': isFocused }"
      >
        <textarea
          ref="textareaRef"
          v-model="messageText"
          @keydown="handleKeydown"
          @input="resizeTextarea"
          @focus="handleFocus"
          @blur="handleBlur"
          class="flex-1 resize-none rounded-lg border-none bg-transparent px-1 py-2 text-base transition duration-150 ease-in-out focus:outline-none"
          :placeholder="$t('chat.placeholder')"
          rows="1"
          style="min-height: 40px; max-height: 200px"
          :aria-label="$t('chat.message_input_label')"
          autofocus
          :maxlength="MAX_CHARS"
        ></textarea>

        <button
          v-if="canDictate"
          type="button"
          data-testid="microphone-button"
          @click="toggleRecording"
          :disabled="isTranscribing"
          :class="microphoneButtonClass"
          :aria-label="microphoneLabel"
          :title="microphoneLabel"
        >
          <svg v-if="isTranscribing" class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
          </svg>
          <svg v-else-if="recorder.isRecording.value" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor">
            <rect x="6" y="6" width="12" height="12" rx="2" />
          </svg>
          <svg
            v-else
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
              d="M12 18.75a6 6 0 0 0 6-6v-1.5m-6 7.5a6 6 0 0 1-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 0 1-3-3V4.5a3 3 0 1 1 6 0v8.25a3 3 0 0 1-3 3Z"
            />
          </svg>
        </button>

        <button
          data-testid="send-button"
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

      <p v-if="voiceError" data-testid="voice-error" class="mt-1 px-2 text-xs text-red-500">
        {{ voiceError }}
      </p>

      <div v-if="isNearLimit" class="mt-1 flex items-center justify-between px-2">
        <div data-testid="char-counter" :class="['text-xs transition-all', charCounterClass]">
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
