<?php

namespace App\Filament\Resources\InterviewResource\Pages;

use Filament\Actions\CreateAction;
use App\Filament\Resources\InterviewResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListInterviews extends ListRecords
{
    protected static string $resource = InterviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
} 