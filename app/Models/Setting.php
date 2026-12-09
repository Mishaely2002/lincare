<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Admin-editable business settings (Admin → Store settings).
 * Read with Setting::get('key'); defaults live in Setting::DEFAULTS.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    private const CACHE_KEY = 'settings.all';

    /** Values used until an administrator saves the settings page. */
    public const DEFAULTS = [
        'free_delivery_threshold' => 70000,   // free delivery in Dar es Salaam when product subtotal is AT LEAST this (TSh)
        'default_delivery_fee' => 3000,       // TSh — placeholder, confirm with the business
        'payment_window_minutes' => 60,       // unpaid orders are cancelled and stock released after this
        'support_phone' => null,              // falls back to config('brand.phone')
        'support_whatsapp' => null,           // falls back to config('brand.whatsapp')
        'support_email' => null,              // falls back to config('brand.email')
        'staff_alert_email' => null,          // internal notifications; falls back to support email
        'delivery_hours' => null,
        'delivery_instructions' => null,      // shown at checkout
    ];

    public static function allValues(): array
    {
        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());
        } catch (\Throwable) {
            $stored = [];   // table missing during install
        }

        return array_merge(self::DEFAULTS, $stored);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::allValues()[$key] ?? null;

        return $value === null || $value === '' ? $default ?? (self::DEFAULTS[$key] ?? null) : $value;
    }

    public static function int(string $key): int
    {
        return (int) (self::get($key) ?? 0);
    }

    /** @param array<string, mixed> $values */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget(self::CACHE_KEY);
    }
}
