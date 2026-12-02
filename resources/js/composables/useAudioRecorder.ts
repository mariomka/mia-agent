import { onBeforeUnmount, ref } from 'vue'

// Chrome and Firefox record Opus in WebM, Safari only AAC in MP4.
const PREFERRED_MIME_TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4']
// Voice stays clear at 32 kbps and keeps the longest recording far below the 2 MB upload limit.
const AUDIO_BITS_PER_SECOND = 32_000
export const MAX_RECORDING_MS = 5 * 60 * 1000

export function isAudioRecordingSupported(): boolean {
  return typeof MediaRecorder !== 'undefined' && typeof navigator.mediaDevices?.getUserMedia === 'function'
}

export function useAudioRecorder(onRecorded: (audio: Blob) => void) {
  const isRecording = ref(false)
  let recorder: MediaRecorder | null = null
  let autoStopTimer: ReturnType<typeof setTimeout> | undefined
  let isDiscarded = false
  let isStarting = false
  let isStartCancelled = false

  async function start() {
    const isBusy = isStarting || recorder !== null

    if (isBusy) {
      return
    }

    isStarting = true
    isStartCancelled = false
    let stream: MediaStream

    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: true })
    } finally {
      isStarting = false
    }

    const stopTracks = () => stream.getTracks().forEach(track => track.stop())

    if (isStartCancelled) {
      stopTracks()

      return
    }

    const mimeType = PREFERRED_MIME_TYPES.find(type => MediaRecorder.isTypeSupported(type))
    const chunks: Blob[] = []

    try {
      recorder = new MediaRecorder(stream, { mimeType, audioBitsPerSecond: AUDIO_BITS_PER_SECOND })
    } catch (error) {
      stopTracks()

      throw error
    }

    recorder.ondataavailable = event => chunks.push(event.data)
    recorder.onstop = () => {
      stopTracks()
      clearTimeout(autoStopTimer)
      isRecording.value = false
      recorder = null

      const audio = new Blob(chunks, { type: chunks[0]?.type || mimeType })
      const hasAudio = audio.size > 0

      if (hasAudio && !isDiscarded) {
        onRecorded(audio)
      }
    }

    recorder.start()
    isRecording.value = true
    autoStopTimer = setTimeout(stop, MAX_RECORDING_MS)
  }

  function stop() {
    if (isStarting) {
      isStartCancelled = true

      return
    }

    if (recorder?.state === 'recording') {
      recorder.stop()
    }
  }

  onBeforeUnmount(() => {
    isDiscarded = true
    stop()
  })

  return { isRecording, start, stop }
}
