<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Support\CatalogueCategories;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the category tree with the official 14 categories (flat, with codes).
 * Matching old categories are renamed (keeps links/history); products from all
 * other categories are moved; the remaining old categories are removed.
 * Idempotent: safe to run again.
 */
class ApplyCategories extends Command
{
    protected $signature = 'lincare:apply-categories {--dry-run : Show what would change without saving}';

    protected $description = 'Replace categories with the official LinCare list (BEV, DAI, … ELE) and move products';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $plan = [];

        DB::beginTransaction();
        try {
            // 1. Create or reuse the 14 official categories (all top-level).
            $official = [];
            $sort = 10;
            foreach (CatalogueCategories::LIST as $code => [$name, $sw, $examples]) {
                $category = Category::withTrashed()->where('code', $code)->first()
                    ?? Category::withTrashed()->whereNull('code')
                        ->whereIn('name', array_keys(array_filter(CatalogueCategories::LEGACY_MAP, fn ($c) => $c === $code)))
                        ->orderByRaw('parent_id IS NOT NULL')->orderByRaw('name = ? DESC', [$name])->first();

                $isNew = ! $category;
                $category ??= new Category;
                $old = $category->exists ? $category->name : null;

                $category->fill([
                    'code' => $code, 'name' => $name, 'name_sw' => $sw, 'description' => 'For example: '.$examples.'.',
                    'parent_id' => null, 'sort_order' => $sort, 'is_active' => true,
                ]);
                $category->slug = Category::uniqueSlug($name, $category->id);
                if ($category->trashed()) {
                    $category->restore();
                }
                $category->save();
                $official[$code] = $category;
                $plan[] = [$code, $name, $isNew ? 'created' : ($old === $name ? 'kept' : "renamed from \"{$old}\"")];
                $sort += 10;
            }
            $officialIds = collect($official)->pluck('id')->all();

            // 2. Move products out of every non-official category.
            $moved = 0;
            Category::withTrashed()->whereNotIn('id', $officialIds)->with('parent')->get()
                ->each(function (Category $old) use ($official, &$moved) {
                    $code = CatalogueCategories::LEGACY_MAP[$old->name]
                        ?? CatalogueCategories::LEGACY_MAP[$old->parent?->name ?? '']
                        ?? 'PAN';
                    $moved += Product::withTrashed()->where('category_id', $old->id)->update(['category_id' => $official[$code]->id]);
                });

            // 3. Remove the old categories (children first; they are now empty).
            $removed = Category::whereNotIn('id', $officialIds)->orderByRaw('parent_id IS NULL')->get();
            foreach ($removed as $old) {
                $old->delete();
            }

            if ($dry) {
                DB::rollBack();
            } else {
                DB::commit();
                AuditLogger::log('categories.replaced', null, null, ['official' => array_keys(CatalogueCategories::LIST), 'products_moved' => $moved, 'removed' => $removed->pluck('name')->all()]);
                Cache::forget('nav-categories');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Code', 'Category', 'Change'], $plan);
        $this->info(($dry ? '[dry run] ' : '')."Products moved: {$moved}. Old categories removed: ".$removed->count().' ('.$removed->pluck('name')->implode(', ').').');
        if (! $dry) {
            $this->line('Next: php artisan lincare:search-rebuild');
        }

        return self::SUCCESS;
    }
}
