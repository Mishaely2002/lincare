<?php

namespace App\Services;

use App\Models\DeliveryArea;
use App\Models\Setting;

/**
 * Server-side delivery charge. The browser never sends a fee.
 *
 * Business rule: delivery is FREE when the area is in Dar es Salaam, the
 * area is marked free-delivery eligible, and the PRODUCT subtotal is at least
 * the configured threshold (default TSh 70,000). Every other delivery pays
 * the area's fee (or the default fee). Total = product subtotal + delivery fee.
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
     * @return array{subtotal:int, delivery_fee:int, total:int, free_delivery:bool, free_area:bool, threshold:int, base_fee:int, area_id:int, area:string, amount_to_free:int}
     */
    public function quote(DeliveryArea $area, int $subtotal): array
    {
        $threshold = Setting::int('free_delivery_threshold');
        $baseFee = max(0, $area->baseFee());
        $freeArea = $area->free_delivery_eligible && self::isFreeRegion($area->region);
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
            'area_id' => $area->id,
            'area' => $area->label(),
            'amount_to_free' => $free || ! $freeArea ? 0 : max(0, $threshold - $subtotal),
        ];
    }
}
