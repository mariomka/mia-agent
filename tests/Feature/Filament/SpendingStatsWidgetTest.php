<?php

declare(strict_types=1);

use App\Filament\Widgets\SpendingStatsWidget;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

pest()->use(RefreshDatabase::class);

it('sums only the last 30 days of spend', function (): void {
    actingAs(User::factory()->create());

    InterviewSession::factory()->create(['cost' => 5, 'created_at' => now()->subDays(10)]);
    InterviewSession::factory()->create(['cost' => 7, 'created_at' => now()->subDays(40)]);

    Livewire::test(SpendingStatsWidget::class)
        ->assertSeeInOrder(['Total Spend', '$12.0000', 'Last 30 Days Spend', '$5.0000']);
});

it('shows sub-cent spend instead of rounding it to zero', function (): void {
    actingAs(User::factory()->create());

    InterviewSession::factory()->create(['cost' => 0.0043, 'created_at' => now()->subDays(10)]);
    InterviewSession::factory()->create(['cost' => 9, 'created_at' => now()->subDays(40)]);

    Livewire::test(SpendingStatsWidget::class)
        ->assertSeeInOrder(['Total Spend', '$9.0043', 'Last 30 Days Spend', '$0.0043']);
});
