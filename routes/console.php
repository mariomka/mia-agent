<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('interview:process-stale')
    ->hourly()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/interview-process-stale.log'));

// Purging first lets the client prune drop clients whose last tokens were just purged.
Schedule::command('passport:purge')->daily();
Schedule::command('oauth:prune-clients')->daily();
