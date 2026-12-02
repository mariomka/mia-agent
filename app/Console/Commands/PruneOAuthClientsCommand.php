<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Passport\Client;

#[Signature('oauth:prune-clients')]
#[Description('Delete public OAuth clients that hold no token a week after registering')]
final class PruneOAuthClientsCommand extends Command
{
    public const int GRACE_DAYS = 7;

    public function handle(): int
    {
        $pruned = Client::query()
            ->whereNull('secret')
            ->where('created_at', '<', now()->subDays(self::GRACE_DAYS))
            ->whereDoesntHave('tokens')
            ->toBase()
            ->delete();

        $this->components->info("Pruned {$pruned} OAuth clients.");

        return self::SUCCESS;
    }
}
