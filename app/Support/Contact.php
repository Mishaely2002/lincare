<?php

namespace App\Support;

use App\Models\Product;

final class Contact
{
    public static function international(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '255'.substr($digits, 1);
        }

        return $digits;
    }

    public static function display(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);

        return strlen($d) === 10 ? substr($d, 0, 4).' '.substr($d, 4, 3).' '.substr($d, 7) : (string) $phone;
    }

    public static function tel(?string $phone): ?string
    {
        return Phone::tel($phone);
    }

    public static function phone(): ?string
    {
        return \App\Models\Setting::get('support_phone') ?: (config('brand.phone') ?: null);
    }

    public static function email(): ?string
    {
        return \App\Models\Setting::get('support_email') ?: (config('brand.email') ?: null);
    }

    public static function whatsappNumber(): ?string
    {
        return self::international(\App\Models\Setting::get('support_whatsapp') ?: config('brand.whatsapp'));
    }

    public static function whatsapp(string $message): ?string
    {
        $n = self::whatsappNumber();

        return $n ? 'https://wa.me/'.$n.'?text='.rawurlencode($message) : null;
    }

    public static function mailto(string $subject, string $body = ''): ?string
    {
        $e = self::email();

        return $e ? 'mailto:'.$e.'?subject='.rawurlencode($subject).($body ? '&body='.rawurlencode($body) : '') : null;
    }

    public static function productMessage(Product $product): string
    {
        return "Habari LinCare! I'm interested in: {$product->name} ({$product->formatted_price}, code {$product->sku}).\n"
            .route('shop.product', $product->slug);
    }

    public static function branches(): array
    {
        return array_map(fn ($b) => $b + ['phone_label' => null], config('brand.branches', []));
    }
}
