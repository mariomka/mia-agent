<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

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
