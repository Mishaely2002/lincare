<?php

namespace App\Observers;

use App\Models\Category;
use App\Models\Product;
use App\Services\AuditLogger;

class CategoryObserver
{
    public function saved(Category $category): void
    {
        \Illuminate\Support\Facades\Cache::forget('nav-categories');
    }

    public function created(Category $category): void
    {
        AuditLogger::log('category.created', $category, null, $category->only(['name', 'parent_id', 'is_active']));
    }

    public function updated(Category $category): void
    {
        AuditLogger::logChanges('category.updated', $category);

        // Visibility of a category affects whether its products may appear in search.
        if ($category->wasChanged('is_active') || $category->wasChanged('parent_id')) {
            $ids = $category->children()->pluck('id')->push($category->id);
            Product::whereIn('category_id', $ids)->chunkById(200, function ($products) {
                foreach ($products as $p) {
                    $p->unsetRelation('category');
                    $p->shouldBeSearchable() ? $p->searchable() : $p->unsearchable();
                }
            });
        }
    }

    public function deleting(Category $category): void
    {
        if ($category->products()->withTrashed()->exists() || $category->children()->exists()) {
            throw new \DomainException('This category still has products or subcategories. Reassign them before deleting.');
        }
    }

    public function deleted(Category $category): void
    {
        \Illuminate\Support\Facades\Cache::forget('nav-categories');
        AuditLogger::log('category.deleted', $category, $category->only(['name']));
    }
}
