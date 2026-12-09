<?php

namespace App\Filament\Widgets;

use App\Models\ProductInquiry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentInquiries extends TableWidget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent product inquiries';

    public static function canView(): bool
    {
        return (bool) auth()->user();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ProductInquiry::query()->with('product')->latest()->limit(10))
            ->columns([
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('name')->label('Customer'),
                TextColumn::make('phone')->label('Phone'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'new' => 'danger', 'contacted' => 'warning', 'resolved' => 'success', default => 'gray' }),
                TextColumn::make('created_at')->label('Date')->since(),
            ])
            ->recordUrl(fn (ProductInquiry $record) => \App\Filament\Resources\ProductInquiries\ProductInquiryResource::getUrl('edit', ['record' => $record]));
    }
}
