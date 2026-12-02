<?php

declare(strict_types=1);

namespace App\Interviews;

/**
 * The query string of an interview link, which every session started from it keeps in its metadata.
 */
final class QueryParameters
{
    /**
     * @param  array<array-key, mixed>  $parameters
     */
    public static function hasInvalidNames(array $parameters): bool
    {
        return array_any(array_keys($parameters), fn (string|int $name): bool => preg_match('/^[A-Za-z0-9_-]{1,50}$/', (string) $name) !== 1);
    }
}
