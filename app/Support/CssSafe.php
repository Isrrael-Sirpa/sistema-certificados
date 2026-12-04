<?php

namespace App\Support;

class CssSafe
{
    public static function color(mixed $value, string $default = '#000000'): string
    {
        $color = is_string($value) ? trim($value) : '';

        return preg_match('/^#(?:[a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $color) === 1 ? $color : $default;
    }

    public static function font(mixed $value): string
    {
        $allowedFonts = config('certificates.allowed_fonts', ['DejaVu Serif', 'DejaVu Sans', 'DejaVu Sans Mono']);

        return is_string($value) && in_array($value, $allowedFonts, true) ? $value : 'DejaVu Serif';
    }

    public static function num(mixed $value, float $min, float $max, float $default = 0): float
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return $default;
        }

        return max($min, min($max, (float) $value));
    }
}
