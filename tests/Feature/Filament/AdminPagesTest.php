<?php

declare(strict_types=1);

use App\Filament\Resources\InterviewResource\Pages\EditInterview;
use App\Filament\Resources\InterviewResource\Pages\ViewInterview;
use App\Interviews\InterviewRules;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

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

it('requires at least one enabled topic when saving an interview', function (): void {
    $interview = Interview::factory()->create();
    $originalTopics = $interview->topics;
    $disabledTopics = array_map(fn (array $topic): array => [...$topic, 'enabled' => false], $originalTopics ?? []);

    Livewire::test(EditInterview::class, ['record' => $interview->getRouteKey()])
        ->fillForm(['topics' => $disabledTopics])
        ->call('save')
        ->assertHasFormErrors(['topics'])
        ->assertSee(InterviewRules::NO_ENABLED_TOPIC_MESSAGE);

    expect($interview->refresh()->topics)->toBe($originalTopics);
});

it('saves an interview with only some topics disabled', function (): void {
    $interview = Interview::factory()->create();
    $topics = $interview->topics ?? [];
    $topics[0]['enabled'] = false;

    Livewire::test(EditInterview::class, ['record' => $interview->getRouteKey()])
        ->fillForm(['topics' => $topics])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($interview->refresh()->enabledTopics())->toHaveCount(3);
});

it('generates a participant link that keeps the interview id', function (): void {
    $interview = Interview::factory()->create();

    Livewire::test(ViewInterview::class, ['record' => $interview->getRouteKey()])
        ->mountAction('generate_url')
        ->fillForm(['query_params' => [['key' => 'interview', 'value' => 'round-2'], ['key' => '2026', 'value' => 'spring']]])
        ->assertMountedActionModalSee("/interviews/{$interview->id}?interview=round-2&2026=spring");
});
