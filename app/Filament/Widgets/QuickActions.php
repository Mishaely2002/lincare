<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\StoreSettings;
use App\Filament\Resources\Inventories\InventoryResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Products\ProductResource;
use Filament\Widgets\Widget;

/** Shortcut buttons; each only appears if the user may use the target page. */
class QuickActions extends Widget
{
    protected static ?int $sort = -6;

    protected string $view = 'filament.widgets.quick-actions';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    protected function getViewData(): array
    {
        $user = auth()->user();
        $actions = [];

        if ($user?->can('products.manage')) {
            $actions[] = ['label' => 'Add Product', 'icon' => 'heroicon-o-cube', 'url' => ProductResource::getUrl('create'), 'tone' => 'blue'];
        }
        if ($user?->can('orders.view')) {
            $actions[] = ['label' => 'Manage Orders', 'icon' => 'heroicon-o-shopping-cart', 'url' => OrderResource::getUrl('index'), 'tone' => 'red'];
        }
        if ($user?->can('inventory.view')) {
            $actions[] = ['label' => 'Check Inventory', 'icon' => 'heroicon-o-archive-box', 'url' => InventoryResource::getUrl('index'), 'tone' => 'blue'];
        }
        if ($user?->can('payments.view')) {
            $actions[] = ['label' => 'View Payments', 'icon' => 'heroicon-o-chart-bar', 'url' => PaymentResource::getUrl('index'), 'tone' => 'red'];
        }
        if ($user?->can('settings.manage')) {
            $actions[] = ['label' => 'Store Settings', 'icon' => 'heroicon-o-cog-6-tooth', 'url' => StoreSettings::getUrl(), 'tone' => 'blue'];
        }

        return ['actions' => $actions];
    }

    public static function canView(): bool
    {
        return (bool) auth()->user();
    }
}