<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Server-side guard against tampered Livewire payloads.
        if (! Auth::user()->can('products.price')) {
            unset($data['price'], $data['compare_at_price']);
        }
        if (! Auth::user()->can('products.publish')) {
            unset($data['status']);
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('View in shop')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn () => route('shop.product', $this->record->slug), shouldOpenInNewTab: true)
                ->visible(fn () => $this->record->isVisibleToCustomers()),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
