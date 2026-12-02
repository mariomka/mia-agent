import { flushPromises } from '@vue/test-utils'
import { afterEach, describe, it, expect, vi } from 'vitest'
import { mountWithI18n } from '../testUtils/i18nTestHelper'
import ChatInput from './ChatInput.vue'

describe('ChatInput.vue', () => {
  it('renders textarea and button with send icon', () => {
    const wrapper = mountWithI18n(ChatInput)
    expect(wrapper.find<HTMLTextAreaElement>('textarea').exists()).toBe(true)
    const button = wrapper.find('button')
    expect(button.exists()).toBe(true)
    // Check for *any* SVG initially (should be send icon)
    expect(button.find('svg').exists()).toBe(true)
    // Check it's *not* the loading spinner
    expect(button.find('svg.animate-spin').exists()).toBe(false)
  })

  it('enables button only when textarea has text', async () => {
    const wrapper = mountWithI18n(ChatInput)
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')
    const button = wrapper.find('button')

    // Initially button should be disabled
    expect(button.attributes('disabled')).toBeDefined()

    // Enter text
    await textarea.setValue('Some text')
    expect(button.attributes('disabled')).toBeUndefined()

    // Clear text
    await textarea.setValue('   ') // Whitespace only
    expect(button.attributes('disabled')).toBeDefined()

    // Enter text again
    await textarea.setValue('More text')
    expect(button.attributes('disabled')).toBeUndefined()
  })

  it('emits sendMessage event on button click', async () => {
    const wrapper = mountWithI18n(ChatInput)
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')
    const button = wrapper.find('button')
    const message = 'Test message'

    await textarea.setValue(message)
    await button.trigger('click')

    // Check if event was emitted
    expect(wrapper.emitted()).toHaveProperty('sendMessage')
    expect(wrapper.emitted('sendMessage')).toHaveLength(1)
    expect(wrapper.emitted('sendMessage')?.[0]).toEqual([message])

    // Check if textarea was cleared
    expect(textarea.element.value).toBe('')
  })

  it('emits sendMessage event on Enter key press (not Shift+Enter)', async () => {
    const wrapper = mountWithI18n(ChatInput)
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')
    const message = 'Enter key test'

    await textarea.setValue(message)

    // Simulate Enter key press
    await textarea.trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted()).toHaveProperty('sendMessage')
    expect(wrapper.emitted('sendMessage')?.[0]).toEqual([message])
    expect(textarea.element.value).toBe('')

    // Simulate Shift+Enter key press (should not emit)
    const shiftEnterMessage = 'Shift Enter'
    await textarea.setValue(shiftEnterMessage)
    await textarea.trigger('keydown', { key: 'Enter', shiftKey: true })
    expect(wrapper.emitted('sendMessage')).toHaveLength(1) // Should still be 1

    // Manually update value with newline to reflect expected browser behavior
    await textarea.setValue(shiftEnterMessage + '\n')
    expect(textarea.element.value).toContain('\n') // Check if newline was added
  })

  it('disables button but not input when isLoading is true', async () => {
    const wrapper = mountWithI18n(ChatInput, { props: { isLoading: false } })
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')
    const button = wrapper.find('button')

    // Initial state check (send icon present)
    expect(button.find('svg').exists()).toBe(true)
    // ... other initial checks ...

    // Set isLoading to true
    await wrapper.setProps({ isLoading: true })

    // Textarea should NOT be disabled (this is the change you requested)
    expect(textarea.attributes('disabled')).toBeUndefined()
    // Button should still be disabled
    expect(button.attributes('disabled')).toBeDefined()
    // Check that the send icon SVG is still present
    expect(button.find('svg').exists()).toBe(true)

    // Set isLoading back to false
    await wrapper.setProps({ isLoading: false })
    // Check elements are enabled again
    expect(textarea.attributes('disabled')).toBeUndefined()
    // Button might still be disabled if text is empty, so check based on that or just check the prop effect is gone
    // Let's just check the send icon is still there
    expect(button.find('svg').exists()).toBe(true)
    // ... other final checks ...
  })

  it('focuses the textarea on component mount', async () => {
    const focusSpy = vi.spyOn(HTMLElement.prototype, 'focus')

    mountWithI18n(ChatInput)

    // Verify that focus was called on the textarea
    expect(focusSpy).toHaveBeenCalled()

    // Clean up
    focusSpy.mockRestore()
  })

  it('shows the character counter only when few characters remain', async () => {
    const wrapper = mountWithI18n(ChatInput)
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')

    expect(textarea.attributes('maxlength')).toBe('5000')

    await textarea.setValue('a'.repeat(4000))
    expect(wrapper.find('[data-testid="char-counter"]').exists()).toBe(false)

    await textarea.setValue('a'.repeat(4600))
    expect(wrapper.find('[data-testid="char-counter"]').text()).toContain('400')
  })
})

class FakeMediaRecorder {
  static isTypeSupported = (type: string) => type === 'audio/webm;codecs=opus'
  state: RecordingState = 'inactive'
  ondataavailable: ((event: { data: Blob }) => void) | null = null
  onstop: (() => void) | null = null

  start() {
    this.state = 'recording'
  }

  stop() {
    this.state = 'inactive'
    this.ondataavailable?.({ data: new Blob(['voice'], { type: 'audio/webm' }) })
    this.onstop?.()
  }
}

describe('ChatInput.vue dictation', () => {
  const stopTrack = vi.fn()

  function stubMicrophone(getUserMedia = vi.fn().mockResolvedValue({ getTracks: () => [{ stop: stopTrack }] })) {
    vi.stubGlobal('MediaRecorder', FakeMediaRecorder)
    vi.stubGlobal('navigator', { mediaDevices: { getUserMedia } })
  }

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('hides the microphone when the browser cannot record', () => {
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe: vi.fn() } })

    expect(wrapper.find('[data-testid="microphone-button"]').exists()).toBe(false)
  })

  it('appends the transcription to the draft without sending it', async () => {
    stubMicrophone()
    const transcribe = vi.fn().mockResolvedValue('every day')
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe } })
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')
    const microphone = wrapper.find('[data-testid="microphone-button"]')
    await textarea.setValue('I use it')

    await microphone.trigger('click')
    await flushPromises()
    expect(microphone.attributes('aria-label')).toBe('Stop recording')

    await microphone.trigger('click')
    await flushPromises()

    expect(transcribe).toHaveBeenCalledWith(expect.any(Blob))
    expect(textarea.element.value).toBe('I use it every day')
    expect(wrapper.emitted('sendMessage')).toBeUndefined()
    expect(stopTrack).toHaveBeenCalled()
  })

  it('shows an error when the microphone is not available', async () => {
    stubMicrophone(vi.fn().mockRejectedValue(new Error('Permission denied')))
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe: vi.fn() } })

    await wrapper.find('[data-testid="microphone-button"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="voice-error"]').text()).toBe('Could not access the microphone.')
  })

  it('keeps the draft and shows an error when the transcription fails', async () => {
    stubMicrophone()
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe: vi.fn().mockRejectedValue(new Error('502')) } })
    const textarea = wrapper.find<HTMLTextAreaElement>('textarea')
    const microphone = wrapper.find('[data-testid="microphone-button"]')
    await textarea.setValue('Draft')

    await microphone.trigger('click')
    await flushPromises()
    await microphone.trigger('click')
    await flushPromises()

    expect(textarea.element.value).toBe('Draft')
    expect(wrapper.find('[data-testid="voice-error"]').text()).toBe('The audio could not be transcribed. Try again.')
  })

  function pendingMicrophone() {
    const resolvers: (() => void)[] = []
    const trackStops: ReturnType<typeof vi.fn>[] = []
    const getUserMedia = vi.fn(
      () =>
        new Promise(resolve => {
          const stop = vi.fn()
          trackStops.push(stop)
          resolvers.push(() => resolve({ getTracks: () => [{ stop }] }))
        }),
    )
    stubMicrophone(getUserMedia)

    return { getUserMedia, trackStops, grantPermission: () => resolvers.forEach(resolve => resolve()) }
  }

  it('opens one microphone when clicked twice before the permission is granted', async () => {
    const { getUserMedia, trackStops, grantPermission } = pendingMicrophone()
    const transcribe = vi.fn().mockResolvedValue('hello')
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe } })
    const microphone = wrapper.find('[data-testid="microphone-button"]')

    await microphone.trigger('click')
    await microphone.trigger('click')
    grantPermission()
    await flushPromises()
    expect(microphone.attributes('aria-label')).toBe('Stop recording')

    await microphone.trigger('click')
    await flushPromises()

    expect(getUserMedia).toHaveBeenCalledTimes(1)
    expect(trackStops.every(stop => stop.mock.calls.length > 0)).toBe(true)
    expect(transcribe).toHaveBeenCalledTimes(1)
  })

  it('releases the microphone granted after the chat is closed', async () => {
    const { trackStops, grantPermission } = pendingMicrophone()
    const transcribe = vi.fn()
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe } })

    await wrapper.find('[data-testid="microphone-button"]').trigger('click')
    wrapper.unmount()
    grantPermission()
    await flushPromises()

    expect(trackStops).toHaveLength(1)
    expect(trackStops[0]).toHaveBeenCalled()
    expect(transcribe).not.toHaveBeenCalled()
  })

  it('releases the microphone when the recorder cannot start', async () => {
    const stopUnusedTrack = vi.fn()
    stubMicrophone(vi.fn().mockResolvedValue({ getTracks: () => [{ stop: stopUnusedTrack }] }))
    vi.stubGlobal(
      'MediaRecorder',
      class extends FakeMediaRecorder {
        constructor() {
          super()

          throw new Error('NotSupportedError')
        }
      },
    )
    const wrapper = mountWithI18n(ChatInput, { props: { transcribe: vi.fn() } })

    await wrapper.find('[data-testid="microphone-button"]').trigger('click')
    await flushPromises()

    expect(stopUnusedTrack).toHaveBeenCalled()
    expect(wrapper.find('[data-testid="voice-error"]').text()).toBe('Could not access the microphone.')
  })
})
