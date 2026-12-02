<?php

declare(strict_types=1);

namespace App\Filament\Filters;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

final class CreatedAtFilter
{
    public static function make(): Filter
    {
        return Filter::make('created_at')
            ->schema([
                DatePicker::make('created_from'),
                DatePicker::make('created_until'),
            ])
            ->query(function (Builder $query, array $data): Builder {
                $from = $data['created_from'] ?? null;
                if (is_string($from)) {
                    $query->whereDate('created_at', '>=', $from);
                }

                $until = $data['created_until'] ?? null;
                if (is_string($until)) {
                    $query->whereDate('created_at', '<=', $until);
                }

                return $query;
            });
    }
}
