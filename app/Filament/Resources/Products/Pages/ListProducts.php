<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\ProductImports\ProductImportResource;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imports')->label('Import / export')->icon(Heroicon::OutlinedArrowsUpDown)->color('gray')
                ->url(ProductImportResource::getUrl())
                ->visible(fn () => ProductImportResource::canViewAny()),
            CreateAction::make(),
        ];
    }
}
