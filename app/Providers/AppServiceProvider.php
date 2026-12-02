<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Streamed chat replies hold a server worker each, so dev needs PHP_CLI_SERVER_WORKERS, which only works without reload.
        DevCommands::artisan('serve --no-reload', 'server');
    }
}
