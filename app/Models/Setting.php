<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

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

    public const DEFAULTS = [
        'free_delivery_threshold' => 70000,
        'default_delivery_fee' => 3000,
        'payment_window_minutes' => 60,
        'support_phone' => null,
        'support_whatsapp' => null,
        'support_email' => null,
        'staff_alert_email' => null,
        'delivery_hours' => null,
        'delivery_instructions' => null,
    ];

    public static function allValues(): array
    {
        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());
        } catch (\Throwable) {
            $stored = [];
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

    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget(self::CACHE_KEY);
    }
}
