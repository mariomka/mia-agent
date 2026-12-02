<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewSessionResource\Pages;

use App\Filament\Resources\InterviewSessionResource;
use Filament\Resources\Pages\ListRecords;
use Override;

final class ListInterviewSessions extends ListRecords
{
    #[Override]
    protected static string $resource = InterviewSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Remove CreateAction as interview sessions are created automatically via the website
        ];
    }
}
