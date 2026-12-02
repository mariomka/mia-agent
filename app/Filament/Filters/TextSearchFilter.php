<?php

declare(strict_types=1);

namespace App\Filament\Filters;

use App\Interviews\LiteralSearch;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

final class TextSearchFilter
{
    /**
     * @param  literal-string  $column
     */
    public static function make(string $column, string $label): Filter
    {
        return Filter::make($column)
            ->schema([
                TextInput::make($column)
                    ->label($label)
                    ->placeholder('Search by '.mb_strtolower($label).'...'),
            ])
            ->query(function (Builder $query, array $data) use ($column): Builder {
                $search = $data[$column] ?? null;
                $hasSearch = is_string($search) && $search !== '';
                if ($hasSearch) {
                    LiteralSearch::apply($query, [$column], $search);
                }

                return $query;
            });
    }
}
