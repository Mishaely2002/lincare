<?php

namespace App\Filament\Resources\ProductInquiries\Pages;

use App\Filament\Resources\ProductInquiries\ProductInquiryResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditProductInquiry extends EditRecord
{
    protected static string $resource = ProductInquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view_product')->label('View product')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->url(fn () => route('shop.product', $this->record->product->slug))
                ->visible(fn () => $this->record->product),
        ];
    }
}
