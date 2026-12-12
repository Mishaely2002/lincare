<?php

namespace App\Services;

use App\Models\DeliveryArea;
use App\Models\Setting;

class DeliveryPricing
{
    public const FREE_REGION = 'Dar es Salaam';

    public static function isFreeRegion(?string $region): bool
    {
        return strcasecmp(trim((string) $region), self::FREE_REGION) === 0;
    }

    public static function progress(int $subtotal): array
    {
        $threshold = max(0, Setting::int('free_delivery_threshold'));

        return [
            'threshold' => $threshold,
            'remaining' => max(0, $threshold - $subtotal),
            'percent' => $threshold > 0 ? (int) min(100, floor($subtotal / $threshold * 100)) : 100,
            'qualifies' => $subtotal >= $threshold,
            'region' => self::FREE_REGION,
        ];
    }

    public function quote(?DeliveryArea $area, int $subtotal): array
    {
        $threshold = Setting::int('free_delivery_threshold');
        $baseFee = max(0, $area ? $area->baseFee() : Setting::int('default_delivery_fee'));
        $freeArea = $area ? $area->free_delivery_eligible && self::isFreeRegion($area->region) : true;
        $free = $freeArea && $subtotal >= $threshold;
        $fee = $free ? 0 : $baseFee;

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $fee,
            'total' => $subtotal + $fee,
            'free_delivery' => $free,
            'free_area' => $freeArea,
            'threshold' => $threshold,
            'base_fee' => $baseFee,
            'area_id' => $area?->id,
            'area' => $area?->label() ?? 'Your shared location',
            'amount_to_free' => $free || ! $freeArea ? 0 : max(0, $threshold - $subtotal),
        ];
    }
}
