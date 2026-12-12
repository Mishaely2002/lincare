<?php

namespace App\Support;

final class Phone
{
    public static function e164(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || preg_match('/[^0-9+\s().\-\/]/', $raw)) {
            return null;
        }

        $plus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D/', '', $raw);

        if (! $plus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $plus = true;
        }

        if (! $plus && strlen($digits) === 10 && $digits[0] === '0') {
            $digits = '255'.substr($digits, 1);
        } elseif (! $plus && strlen($digits) === 9 && $digits[0] !== '0') {
            $digits = '255'.$digits;
        }

        if (str_starts_with($digits, '255')) {
            return preg_match('/^255[1-9]\d{8}$/', $digits) ? '+'.$digits : null;
        }

        return ($plus || strlen($digits) >= 11) && preg_match('/^[1-9]\d{7,14}$/', $digits) ? '+'.$digits : null;
    }

    public static function isValid(?string $raw): bool
    {
        return self::e164($raw) !== null;
    }

    public static function tel(?string $raw): ?string
    {
        $n = self::e164($raw);

        return $n ? 'tel:'.$n : null;
    }

    public static function display(?string $raw): string
    {
        $n = self::e164($raw);
        if ($n && str_starts_with($n, '+255')) {
            $local = '0'.substr($n, 4);

            return substr($local, 0, 4).' '.substr($local, 4, 3).' '.substr($local, 7);
        }

        return trim((string) $raw);
    }

    public static function rule(): \Closure
    {
        return function (string $attribute, $value, $fail) {
            if (filled($value) && ! self::isValid((string) $value)) {
                $fail('Enter a valid telephone number, e.g. 0712 345 678 or +255 712 345 678.');
            }
        };
    }
}
