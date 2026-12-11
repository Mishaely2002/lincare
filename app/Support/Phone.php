<?php

namespace App\Support;

/**
 * Telephone numbers for click-to-call links.
 *
 * The number a customer typed is always stored unchanged; these helpers only
 * build a normalised international (E.164) copy for `tel:` links. Tanzanian
 * numbers are converted to +255; anything that is not a plausible number
 * returns null, so no link is shown (numbers are never guessed or substituted).
 */
final class Phone
{
    /** "0712 345 678" | "712345678" | "255712345678" | "+255 712 345 678" | "00255…" → "+255712345678". */
    public static function e164(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || preg_match('/[^0-9+\s().\-\/]/', $raw)) {
            return null;                                   // letters or other junk: not a phone number
        }

        $plus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D/', '', $raw);

        if (! $plus && str_starts_with($digits, '00')) {   // 00255… international dialling prefix
            $digits = substr($digits, 2);
            $plus = true;
        }

        // Tanzania: 0XXXXXXXXX (10 digits) or the 9-digit national number without the 0.
        if (! $plus && strlen($digits) === 10 && $digits[0] === '0') {
            $digits = '255'.substr($digits, 1);
        } elseif (! $plus && strlen($digits) === 9 && $digits[0] !== '0') {
            $digits = '255'.$digits;
        }

        if (str_starts_with($digits, '255')) {
            // Tanzanian numbers have 9 digits after the country code; the first is never 0.
            return preg_match('/^255[1-9]\d{8}$/', $digits) ? '+'.$digits : null;
        }

        // Other countries: only accept an explicit international number (E.164: 8–15 digits).
        return ($plus || strlen($digits) >= 11) && preg_match('/^[1-9]\d{7,14}$/', $digits) ? '+'.$digits : null;
    }

    public static function isValid(?string $raw): bool
    {
        return self::e164($raw) !== null;
    }

    /** "tel:+255712345678" or null. */
    public static function tel(?string $raw): ?string
    {
        $n = self::e164($raw);

        return $n ? 'tel:'.$n : null;
    }

    /** Human format for display: "0712 345 678" for Tanzanian numbers, otherwise as typed. */
    public static function display(?string $raw): string
    {
        $n = self::e164($raw);
        if ($n && str_starts_with($n, '+255')) {
            $local = '0'.substr($n, 4);

            return substr($local, 0, 4).' '.substr($local, 4, 3).' '.substr($local, 7);
        }

        return trim((string) $raw);
    }

    /** Laravel validation rule closure for form requests / Filament fields. */
    public static function rule(): \Closure
    {
        return function (string $attribute, $value, $fail) {
            if (filled($value) && ! self::isValid((string) $value)) {
                $fail('Enter a valid telephone number, e.g. 0712 345 678 or +255 712 345 678.');
            }
        };
    }
}
