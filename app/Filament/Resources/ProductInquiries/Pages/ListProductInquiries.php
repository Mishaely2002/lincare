<?php

namespace App\Filament\Resources\ProductInquiries\Pages;

use App\Filament\Resources\ProductInquiries\ProductInquiryResource;
use Filament\Resources\Pages\ListRecords;

class ListProductInquiries extends ListRecords
{
    protected static string $resource = ProductInquiryResource::class;
}
