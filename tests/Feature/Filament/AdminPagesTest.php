<?php

use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    actingAs(User::factory()->create());
});

it('renders the admin pages', function (string $routeName) {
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

it('renders a completed interview session with its result', function () {
    $interview = Interview::factory()->create();
    $session = InterviewSession::factory()->for($interview)->create([
        'status' => 'completed',
        'messages' => [
            ['type' => 'user', 'content' => 'Hello'],
            ['type' => 'assistant', 'content' => 'Hi there'],
        ],
    ]);

    $this->get(route('filament.admin.resources.interview-sessions.view', $session))->assertOk();
});
