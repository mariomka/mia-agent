<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $isLocal = app()->isLocal();

        if ($isLocal) {
            User::query()->firstOrCreate(
                ['email' => 'admin@example.com'],
                ['name' => 'Admin', 'password' => 'password'],
            );
        }

        $this->call([
            MiaAgentDemoSeeder::class,
        ]);
    }
}
