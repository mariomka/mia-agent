<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewResource\Pages;

use App\Filament\Resources\InterviewResource;
use Filament\Resources\Pages\CreateRecord;
use Override;

final class CreateInterview extends CreateRecord
{
    #[Override]
    protected static string $resource = InterviewResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
