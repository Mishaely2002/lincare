<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Widgets\Widget;

/** "Products Management": a scrollable strip of recent products with price and stock state. */
class ProductsShowcase extends Widget
{
    protected static ?int $sort = -5;

    protected string $view = 'filament.widgets.products-showcase';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('products.view');
    }

    protected function getViewData(): array
    {
        $products = Product::with(['images', 'inventory'])->latest('updated_at')->limit(12)->get();

        return [
            'products' => $products->map(function (Product $p) {
                $available = $p->availableQuantity();
                $threshold = $p->inventory?->low_stock_threshold ?? 0;

                return [
                    'name' => $p->name,
                    'price' => $p->formatted_price,
                    'image' => $p->primary_image_url,
                    'url' => ProductResource::getUrl('edit', ['record' => $p]),
                    'status' => $p->status !== 'published' ? ['Draft', 'gray'] : ($available <= 0 ? ['Out of stock', 'danger'] : ($available <= $threshold ? ['Low stock ('.$available.')', 'warning'] : ['In Stock', 'success'])),
                ];
            }),
            'allUrl' => ProductResource::getUrl('index'),
        ];
    }
}