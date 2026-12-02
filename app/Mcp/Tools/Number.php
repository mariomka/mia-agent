<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

/**
 * Reads numbers from validated input and aggregate query rows, which arrive untyped.
 */
final class Number
{
    public static function toFloat(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    public static function toInt(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
