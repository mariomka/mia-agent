<?php

declare(strict_types=1);

use App\Agents\InterviewAgent;
use App\Interviews\InterviewRules;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LocalTestSeeder;
use Database\Seeders\MiaAgentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabase::class);

it('creates a local admin user that can sign in', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admins = User::query()->where('email', 'admin@example.com')->get();
    expect($admins)->toHaveCount(1)
        ->and(Hash::check('password', $admins->first()->password))->toBeTrue();
});

it('does not create the admin user outside local', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'admin@example.com')->exists())->toBeFalse();
});

it('seeds interviews that pass the admin form limits, render in the admin and start a chat', function (string $seeder): void {
    InterviewAgent::fake(fn (): string => 'Hi, I am the agent.');
    $this->seed($seeder);
    actingAs(User::factory()->create());

    foreach (Interview::query()->get() as $interview) {
        $attributes = $interview->only(array_keys(InterviewRules::create()));
        $attributes['status'] = $interview->status->value;
        expect(Validator::make($attributes, InterviewRules::create())->errors()->all())->toBeEmpty();

        $this->get(route('filament.admin.resources.interviews.view', $interview))->assertOk();

        $session = InterviewSession::factory()->for($interview)->create();
        $stream = (string) postJson('/chat', ['sessionId' => $session->id, 'interviewId' => $interview->id])->streamedContent();

        expect($stream)->not->toContain('"error"')
            ->and(array_column($session->refresh()->messages, 'content'))->toContain('Hi, I am the agent.');
    }
})->with([MiaAgentDemoSeeder::class, LocalTestSeeder::class]);
