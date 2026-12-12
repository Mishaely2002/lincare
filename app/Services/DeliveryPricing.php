<?php

namespace App\Services;

use App\Models\DeliveryArea;
use App\Models\Setting;

/**
 * Server-side delivery charge. The browser never sends a fee.
 *
 * Business rule: delivery is FREE when the PRODUCT subtotal is at least the
 * configured threshold (default TSh 70,000) and, for orders tied to a delivery
 * area, that area is in Dar es Salaam and free-delivery eligible. Orders placed
 * with the customer's shared location (no area chosen) pay the standard fee from
 * Settings. Total = product subtotal + delivery fee.
 */
class DeliveryPricing
{
    public const FREE_REGION = 'Dar es Salaam';

    public static function isFreeRegion(?string $region): bool
    {
        return strcasecmp(trim((string) $region), self::FREE_REGION) === 0;
    }

    /** Does a product subtotal reach the free-delivery threshold? */
    public static function meetsThreshold(int $subtotal): bool
    {
        return $subtotal >= Setting::int('free_delivery_threshold');
    }

    /**
     * Progress towards free delivery for a cart (area not chosen yet).
     *
     * @return array{threshold:int, remaining:int, percent:int, qualifies:bool, region:string}
     */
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

    /**
     * @param  ?DeliveryArea  $area  null = delivery to the customer's shared location (standard fee)
     * @return array{subtotal:int, delivery_fee:int, total:int, free_delivery:bool, free_area:bool, threshold:int, base_fee:int, area_id:?int, area:string, amount_to_free:int}
     */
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
