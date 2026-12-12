<?php

namespace App\Support;

final class Money
{
    public static function format(int|null $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        return 'TSh '.number_format($amount, 0, '.', ',');
    }

    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        $clean = preg_replace('/(tsh|tzs|\s|,)/i', '', (string) $value);

        if ($clean === '' || ! preg_match('/^\d+(\.0+)?$/', $clean)) {
            return null;
        }

        return (int) explode('.', $clean)[0];
    }
}
