<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;

/**
 * Customer communication links built ONLY from configured contacts
 * (config/brand.php / .env). Anything not configured returns null and
 * the matching button is not shown.
 */
final class Contact
{
    /** "0717 998 873" → "255717998873" (international, digits only). */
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

    /** Click-to-call link (tel:+255…) — see App\Support\Phone for the normalisation rules. */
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

    /** Build a WhatsApp/email message for a checkout cart. */
    public static function checkoutMessage(\Illuminate\Support\Collection $items, int $subtotal): string
    {
        $lines = ["Habari LinCare! I want to place an order:"];
        foreach ($items as $item) {
            $product = $item->product;
            $lines[] = "- {$product->name} x{$item->quantity} @ " . \App\Support\Money::format($item->unit_price) . " = " . \App\Support\Money::format($item->unit_price * $item->quantity);
        }
        $lines[] = "Total: " . \App\Support\Money::format($subtotal);
        $lines[] = "I have a question before paying.";
        return implode("\n", $lines);
    }

    /** Build a WhatsApp/email message for a confirmed order. */
    public static function orderMessage(Order $order): string
    {
        $lines = [
            "Habari LinCare! I placed order #{$order->order_number}.",
            "Customer: {$order->customer_name}",
            "Phone: {$order->customer_phone}",
            "Total: " . \App\Support\Money::format($order->total),
            "Payment: ".$order->paymentLabel(),
            "",
            "Items:",
        ];
        foreach ($order->items as $item) {
            $lines[] = "- {$item->display_name} x{$item->quantity} @ " . \App\Support\Money::format($item->unit_price) . " = " . \App\Support\Money::format($item->line_total);
        }
        if ($order->notes) {
            $lines[] = "";
            $lines[] = "Notes: {$order->notes}";
        }
        return implode("\n", $lines);
    }

    /** @return list<array{name:string,address:string,phone:string,phone_label:?string}> */
    public static function branches(): array
    {
        return array_map(fn ($b) => $b + ['phone_label' => null], config('brand.branches', []));
    }
}
