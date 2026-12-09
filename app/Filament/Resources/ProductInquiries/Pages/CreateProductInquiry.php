<?php

namespace App\Filament\Resources\ProductInquiries\Pages;

use App\Filament\Resources\ProductInquiries\ProductInquiryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProductInquiry extends CreateRecord
{
    protected static string $resource = ProductInquiryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
