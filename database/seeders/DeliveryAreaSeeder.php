<?php

namespace Database\Seeders;

use App\Models\DeliveryArea;
use Illuminate\Database\Seeder;

/**
 * Starting delivery coverage for Dar es Salaam. Only creates rows that do not
 * exist yet, so admin edits (fees, deactivations) are never overwritten.
 * Review and adjust in Admin → Delivery areas before going live.
 */
class DeliveryAreaSeeder extends Seeder
{
    public const AREAS = [
        'Kinondoni' => ['Bunju', 'Kawe', 'Kinondoni', 'Kunduchi', 'Mabwepande', 'Mbezi Juu', 'Mbweni', 'Mikocheni', 'Msasani', 'Mwananyamala', 'Wazo'],
        'Ubungo' => ['Goba', 'Kimara', 'Kwembe', 'Mbezi', 'Manzese', 'Sinza', 'Ubungo'],
        'Ilala' => ['Buguruni', 'Ilala', 'Kariakoo', 'Kivukoni', 'Tabata', 'Upanga Mashariki', 'Upanga Magharibi'],
        'Temeke' => ['Chang\'ombe', 'Keko', 'Kurasini', 'Mbagala', 'Temeke'],
        'Kigamboni' => ['Kibada', 'Kigamboni', 'Vijibweni'],
    ];

    public function run(): void
    {
        foreach (self::AREAS as $district => $wards) {
            foreach ($wards as $i => $ward) {
                DeliveryArea::firstOrCreate(
                    ['region' => 'Dar es Salaam', 'district' => $district, 'ward' => $ward],
                    ['delivery_fee' => null, 'free_delivery_eligible' => true, 'is_active' => true, 'sort_order' => $i * 10],
                );
            }
        }
    }
}
