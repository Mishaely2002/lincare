<?php

namespace App\Support;

/**
 * TZS money helpers.
 *
 * Rounding rule: amounts are whole Tanzanian shillings stored as integers.
 * Line totals are unit price × quantity (exact integer maths); no
 * fractional shillings are ever produced, so no rounding is needed.
 */
final class Money
{
    public static function format(int|null $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        return 'TSh '.number_format($amount, 0, '.', ',');
    }

    /** Parse "12,500", "TSh 12500", "12500.00" into whole shillings, or null if invalid. */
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
