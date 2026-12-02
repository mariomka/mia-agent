<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewResource\Pages;

use App\Filament\Resources\InterviewResource;
use App\Models\Interview;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Override;

final class EditInterview extends EditRecord
{
    #[Override]
    protected static string $resource = InterviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open_interview')
                ->label('Open Interview')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('success')
                ->url(fn (): string => $this->interview()->url())
                ->openUrlInNewTab(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return InterviewResource::getUrl('index');
    }

    private function interview(): Interview
    {
        $record = $this->getRecord();
        assert($record instanceof Interview);

        return $record;
    }
}
