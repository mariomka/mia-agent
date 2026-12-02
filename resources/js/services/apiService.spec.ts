import { afterEach, describe, expect, it, vi } from 'vitest'
import type { ChatStreamEvent } from '@/types/chat'
import { ChatRequestError, streamChat, transcribeAudio } from './apiService'

const payload = { sessionId: 'session-1', interviewId: 'interview-1', chatInput: 'Hello' }

function streamResponse(chunks: string[]): Response {
  const encoder = new TextEncoder()
  const body = new ReadableStream<Uint8Array>({
    start(controller) {
      chunks.forEach(chunk => controller.enqueue(encoder.encode(chunk)))
      controller.close()
    },
  })

  return new Response(body, { status: 200, headers: { 'Content-Type': 'text/event-stream' } })
}

async function collect(response: Response): Promise<ChatStreamEvent[]> {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response))
  const events: ChatStreamEvent[] = []
  await streamChat(payload, event => events.push(event))

  return events
}

describe('streamChat', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
  })

  it('posts the payload with the XSRF token', async () => {
    document.cookie = 'XSRF-TOKEN=abc%3D'
    const fetchMock = vi.fn().mockResolvedValue(streamResponse(['data: {"type":"done"}\n\n']))
    vi.stubGlobal('fetch', fetchMock)

    await streamChat(payload, () => {})

    expect(fetchMock).toHaveBeenCalledWith(
      '/chat',
      expect.objectContaining({
        method: 'POST',
        body: JSON.stringify(payload),
        headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'abc=' }),
      }),
    )
  })

  it('emits each event in order', async () => {
    const events = await collect(
      streamResponse([
        'data: {"type":"message","text":"Welcome"}\n\n',
        'data: {"type":"delta","text":"Hi"}\n\ndata: {"type":"finished"}\n\n',
      ]),
    )

    expect(events).toEqual([{ type: 'message', text: 'Welcome' }, { type: 'delta', text: 'Hi' }, { type: 'finished' }])
  })

  it('stops reading once the interview is finished even if the connection stays open', async () => {
    const encoder = new TextEncoder()
    const openBody = new ReadableStream<Uint8Array>({
      start(controller) {
        controller.enqueue(encoder.encode('data: {"type":"message","text":"Bye"}\n\ndata: {"type":"finished"}\n\n'))
      },
    })

    const events = await collect(new Response(openBody, { status: 200 }))

    expect(events).toEqual([{ type: 'message', text: 'Bye' }, { type: 'finished' }])
  })

  it('joins events split across chunks', async () => {
    const events = await collect(
      streamResponse(['data: {"type":"del', 'ta","text":"Hel', 'lo"}\n', '\ndata: {"type":"done"}\n\n']),
    )

    expect(events).toEqual([{ type: 'delta', text: 'Hello' }, { type: 'done' }])
  })

  it('rejects a stream that ends without a done, finished or error event', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(streamResponse(['data: {"type":"delta","text":"Half a reply"}\n\n'])),
    )
    const events: ChatStreamEvent[] = []

    const failure = streamChat(payload, event => events.push(event))

    await expect(failure).rejects.toMatchObject({ message: 'The reply could not be completed.', finished: false })
    expect(events).toEqual([{ type: 'delta', text: 'Half a reply' }])
  })

  it('emits a trailing event without separator', async () => {
    const events = await collect(streamResponse(['data: {"type":"finished"}']))

    expect(events).toEqual([{ type: 'finished' }])
  })

  it('throws a request error with the finished flag on failure responses', async () => {
    const response = Response.json({ error: 'Already completed', finished: true }, { status: 409 })
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response))

    const failure = streamChat(payload, () => {})

    await expect(failure).rejects.toBeInstanceOf(ChatRequestError)
    await expect(failure).rejects.toMatchObject({ message: 'Already completed', finished: true })
  })

  it('falls back to the status code when the error body is not JSON', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('<html>', { status: 500 })))

    await expect(streamChat(payload, () => {})).rejects.toMatchObject({ message: 'API Error: 500', finished: false })
  })
})

describe('transcribeAudio', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('uploads the recording and returns the text', async () => {
    const fetchMock = vi.fn().mockResolvedValue(Response.json({ text: 'Hello there' }))
    vi.stubGlobal('fetch', fetchMock)
    const audio = new Blob(['voice'], { type: 'audio/webm' })

    const text = await transcribeAudio({ sessionId: 'session-1', interviewId: 'interview-1' }, audio)

    const body = fetchMock.mock.calls[0]?.[1]?.body as FormData
    expect(text).toBe('Hello there')
    expect(fetchMock).toHaveBeenCalledWith('/chat/transcription', expect.objectContaining({ method: 'POST' }))
    expect(body.get('sessionId')).toBe('session-1')
    expect(body.get('audio')).toBeInstanceOf(Blob)
  })

  it('throws a request error with the finished flag on failure responses', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ error: 'Done', finished: true }, { status: 409 })))

    await expect(
      transcribeAudio({ sessionId: 'session-1', interviewId: 'interview-1' }, new Blob(['voice'])),
    ).rejects.toEqual(new ChatRequestError('Done', true))
  })
})
