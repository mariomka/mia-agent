<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\InterviewSessionStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\TranscriptionUsage;
use Laravel\Ai\Responses\TranscriptionResponse;
use Laravel\Ai\Transcription;
use RuntimeException;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabase::class);

function transcribe(InterviewSession $session, ?UploadedFile $audio): TestResponse
{
    return post('/chat/transcription', array_filter([
        'sessionId' => $session->id,
        'interviewId' => $session->interview_id,
        'audio' => $audio,
    ]), ['Accept' => 'application/json']);
}

function recording(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('voice.webm', 'fake opus audio');
}

it('transcribes the recording with the configured model', function (): void {
    config(['agent.transcription' => ['provider' => 'openai', 'model' => 'gpt-transcribe']]);
    Transcription::fake([' I use it every day. ']);
    $session = InterviewSession::factory()->for(Interview::factory())->create();

    transcribe($session, recording())->assertOk()->assertExactJson(['text' => 'I use it every day.']);

    Transcription::assertGenerated(fn (TranscriptionPrompt $prompt): bool => $prompt->model === 'gpt-transcribe'
        && $prompt->audio->name() === 'recording.webm');
});

function transcriptionLasting(float $seconds): TranscriptionResponse
{
    return new TranscriptionResponse('Hello', new Collection, new TranscriptionUsage(audioSeconds: $seconds), new Meta);
}

it('adds the audio duration and cost to the session, apart and in the total', function (): void {
    config(['agent.transcription.model' => 'gpt-transcribe', 'agent.transcription_pricing' => ['gpt-transcribe' => 0.006]]);
    Transcription::fake([transcriptionLasting(30), transcriptionLasting(15.5)]);
    $session = InterviewSession::factory()->for(Interview::factory())->create(['cost' => 1]);

    transcribe($session, recording())->assertOk();
    transcribe($session, recording())->assertOk();

    $session->refresh();
    expect((float) $session->audio_seconds)->toBe(45.5)
        ->and((float) $session->audio_cost)->toBe(0.00455)
        ->and((float) $session->cost)->toBe(1.00455);
});

it('keeps the audio cost when a concurrent chat turn adds its usage afterwards', function (): void {
    config([
        'agent.model' => 'chat-model',
        'agent.pricing' => ['chat-model' => ['input' => 1.0, 'output' => 1.0]],
        'agent.transcription.model' => 'gpt-transcribe',
        'agent.transcription_pricing' => ['gpt-transcribe' => 0.006],
    ]);
    Transcription::fake([transcriptionLasting(60)]);
    $session = InterviewSession::factory()->for(Interview::factory())->create(['cost' => 0]);
    $sessionLoadedByChatTurn = InterviewSession::query()->findOrFail($session->id);

    transcribe($session, recording())->assertOk();
    $sessionLoadedByChatTurn->addUsage(new TextUsage(1_000, 1_000));
    $sessionLoadedByChatTurn->appendMessages([['type' => 'user', 'content' => 'Hi']]);

    expect((float) $session->refresh()->cost)->toBe(0.008);
});

it('records the audio duration at no cost and warns when the model has no pricing', function (): void {
    config(['agent.transcription.model' => 'unpriced-transcriber']);
    Log::spy();
    Transcription::fake([transcriptionLasting(30)]);
    $session = InterviewSession::factory()->for(Interview::factory())->create(['cost' => 0]);

    transcribe($session, recording())->assertOk();

    $session->refresh();
    expect((float) $session->cost)->toBe(0.0)
        ->and((float) $session->audio_cost)->toBe(0.0)
        ->and((float) $session->audio_seconds)->toBe(30.0);
    Log::shouldHaveReceived('warning')->with('No audio pricing or duration for transcription model [unpriced-transcriber], recording zero cost.');
});

it('does not store the transcription in the session', function (): void {
    Transcription::fake(['Hello']);
    $session = InterviewSession::factory()->for(Interview::factory())->create(['messages' => []]);

    transcribe($session, recording())->assertOk();

    expect($session->refresh()->messages)->toBeEmpty();
});

it('returns a 502 when the provider fails', function (): void {
    Transcription::fake(fn (): never => throw new RuntimeException('Provider down'));
    $session = InterviewSession::factory()->for(Interview::factory())->create();

    transcribe($session, recording())->assertStatus(502)->assertJson(['error' => 'The audio could not be transcribed.']);
});

it('validates the audio', function (): void {
    Transcription::fake()->preventStrayTranscriptions();
    $session = InterviewSession::factory()->for(Interview::factory())->create();

    transcribe($session, null)->assertUnprocessable()->assertJsonValidationErrors('audio');
    transcribe($session, UploadedFile::fake()->create('voice.webm', 3_000))->assertUnprocessable()->assertJsonValidationErrors('audio');
    transcribe($session, UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
        ->assertUnprocessable()->assertJsonValidationErrors('audio');
});

it('rejects finished sessions', function (): void {
    Transcription::fake()->preventStrayTranscriptions();
    $session = InterviewSession::factory()->for(Interview::factory())->create(['status' => InterviewSessionStatus::completed]);

    transcribe($session, recording())->assertConflict()->assertJson(['finished' => true]);
});

it('returns 404 for sessions of another interview', function (): void {
    $session = InterviewSession::factory()->for(Interview::factory())->create();
    $session->interview_id = Interview::factory()->create()->id;

    transcribe($session, recording())->assertNotFound();
});

it('keeps its own rate limit apart from chat turns', function (): void {
    foreach (range(1, 60) as $attempt) {
        postJson('/chat', [])->assertUnprocessable();
    }

    postJson('/chat', [])->assertTooManyRequests();
    postJson('/chat/transcription', [])->assertUnprocessable();
});

it('throttles more than 20 recordings a minute from one address', function (): void {
    foreach (range(1, 20) as $attempt) {
        postJson('/chat/transcription', [])->assertUnprocessable();
    }

    postJson('/chat/transcription', [])->assertTooManyRequests();
});

it('rejects ids that are not uuid strings', function (): void {
    Transcription::fake()->preventStrayTranscriptions();
    $session = InterviewSession::factory()->for(Interview::factory())->create();

    post('/chat/transcription', ['sessionId' => [$session->id], 'interviewId' => [$session->interview_id], 'audio' => recording()], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sessionId', 'interviewId']);
});
