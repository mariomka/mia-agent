<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewSessionResource\Pages;

use App\Filament\Resources\InterviewSessionResource;
use Filament\Resources\Pages\CreateRecord;
use Override;

final class CreateInterviewSession extends CreateRecord
{
    #[Override]
    protected static string $resource = InterviewSessionResource::class;
}
