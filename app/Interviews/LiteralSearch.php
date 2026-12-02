<?php

declare(strict_types=1);

namespace App\Interviews;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Matches text anywhere in a column, taking `%` and `_` literally instead of as LIKE wildcards.
 */
final class LiteralSearch
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  non-empty-list<literal-string>  $columns
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, array $columns, string $text): Builder
    {
        // "!" escapes the same way in SQLite, MySQL and Postgres, unlike a backslash.
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';

        return $query->where(function (Builder $query) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $query->orWhereRaw($column." like ? escape '!'", [$pattern]);
            }
        });
    }
}
