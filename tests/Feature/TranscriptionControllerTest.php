<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\InterviewSessionStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Transcription;
use RuntimeException;

use function Pest\Laravel\post;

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
