<?php

namespace App\Filament\Resources\Riders\Pages;

use App\Filament\Resources\Riders\RiderResource;
use App\Models\Rider;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Access;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\DB;

class ManageRiders extends ManageRecords
{
    protected static string $resource = RiderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Register rider')
                ->using(fn (array $data) => self::saveRider(new Rider, $data)),
        ];
    }

    /** Creates/updates the rider's sign-in account and rider profile together. */
    public static function saveRider(Rider $rider, array $data): Rider
    {
        return DB::transaction(function () use ($rider, $data) {
            $user = $rider->user ?? new User;
            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'], 'is_active' => (bool) ($data['is_active'] ?? true)]);
            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
            }
            $user->email_verified_at ??= now();   // registered by an administrator: active straight away
            $user->save();
            $user->assignRole(Access::RIDER);

            $rider->fill([
                'user_id' => $user->id,
                'phone' => $data['phone'],
                'vehicle' => $data['vehicle'],
                'plate_number' => $data['plate_number'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            AuditLogger::log($rider->wasRecentlyCreated ? 'rider.created' : 'rider.updated', $rider, null, ['user_id' => $user->id, 'is_active' => $rider->is_active]);

            return $rider;
        });
    }
}