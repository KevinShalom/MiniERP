<?php

namespace App\Support;

class Money
{
    public static function format(float|int|string|null $amount): string
    {
        $value = round((float) $amount, 2);

        return ($value < 0 ? '−$' : '$').number_format(abs($value), 2);
    }

    public static function round(float|int|string $amount): float
    {
        return round((float) $amount, 2);
    }
}
