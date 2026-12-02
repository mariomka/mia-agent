<?php

declare(strict_types=1);

use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

pest()->use(RefreshDatabase::class);

beforeEach(function (): void {
    actingAs(User::factory()->create());
});

it('renders the admin pages', function (string $routeName): void {
    $session = InterviewSession::factory()->create();
    $parameters = [
        'record' => str_contains($routeName, 'interview-sessions') ? $session->id : $session->interview_id,
    ];

    $this->get(route($routeName, $parameters))->assertOk();
})->with([
    'filament.admin.pages.dashboard',
    'filament.admin.resources.interviews.index',
    'filament.admin.resources.interviews.create',
    'filament.admin.resources.interviews.view',
    'filament.admin.resources.interviews.edit',
    'filament.admin.resources.interview-sessions.index',
    'filament.admin.resources.interview-sessions.view',
]);

it('renders a completed interview session with its result', function (): void {
    $interview = Interview::factory()->create();
    $session = InterviewSession::factory()->for($interview)->create([
        'status' => 'completed',
        'cost' => '0.004313',
        'audio_seconds' => '65.4',
        'audio_cost' => '0.0049',
        'messages' => [
            ['type' => 'user', 'content' => 'Hello'],
            ['type' => 'assistant', 'content' => 'Hi there'],
        ],
    ]);

    $this->get(route('filament.admin.resources.interview-sessions.view', $session))
        ->assertOk()
        ->assertSeeText($session->id)
        ->assertSeeText('$0.0043')
        ->assertSeeText('1m 5s')
        ->assertSeeText('$0.0049');
});

it('labels interview statuses for humans', function (): void {
    Interview::factory()->create(['status' => 'published']);

    $this->get(route('filament.admin.resources.interviews.index'))
        ->assertOk()
        ->assertSeeText('Published');
});
