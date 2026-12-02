<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelServiceProvider;
use App\Providers\OAuthServiceProvider;

return [
    AppServiceProvider::class,
    AdminPanelServiceProvider::class,
    OAuthServiceProvider::class,
];
