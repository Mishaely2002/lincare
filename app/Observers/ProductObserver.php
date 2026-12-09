<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class ProductObserver
{
    public function creating(Product $product): void
    {
        $product->created_by ??= Auth::id();
        $product->updated_by ??= Auth::id();
    }

    public function updating(Product $product): void
    {
        if (Auth::id()) {
            $product->updated_by = Auth::id();
        }
    }

    public function created(Product $product): void
    {
        AuditLogger::log('product.created', $product, null, $product->only([
            'sku', 'name', 'price', 'status', 'category_id', 'unit_id',
        ]));
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged('price')) {
            AuditLogger::log('product.price_changed', $product,
                ['price' => $product->getOriginal('price')], ['price' => $product->price]);
        }

        if ($product->wasChanged('status')) {
            AuditLogger::log('product.status_changed', $product,
                ['status' => $product->getOriginal('status')], ['status' => $product->status]);
        }

        $other = array_diff_key($product->getChanges(), array_flip(['price', 'status', 'updated_by', 'updated_at', 'published_at']));
        if ($other !== []) {
            AuditLogger::log('product.updated', $product, array_intersect_key($product->getOriginal(), $other), $other);
        }
    }

    public function deleted(Product $product): void
    {
        AuditLogger::log($product->isForceDeleting() ? 'product.force_deleted' : 'product.deleted', $product,
            $product->only(['sku', 'name', 'status']));
    }

    public function restored(Product $product): void
    {
        AuditLogger::log('product.restored', $product);
    }
}
