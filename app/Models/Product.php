<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

class Product extends Model
{
    use HasFactory, Searchable, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'sku', 'barcode', 'name', 'name_sw', 'slug', 'short_description', 'description',
        'category_id', 'brand', 'unit_id', 'pack_size', 'price', 'compare_at_price',
        'status', 'is_featured', 'max_per_order', 'tags', 'attributes',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'is_featured' => 'boolean',
            'max_per_order' => 'integer',
            'tags' => 'array',
            'attributes' => 'array',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (blank($product->slug)) {
                $product->slug = static::uniqueSlug($product->name, $product->id);
            }
            $product->sku = strtoupper(trim((string) $product->sku));
            $product->barcode = filled($product->barcode) ? trim($product->barcode) : null;
            if ($product->status === self::STATUS_PUBLISHED && ! $product->published_at) {
                $product->published_at = now();
            }
        });

        static::created(function (Product $product) {
            $product->inventory()->firstOrCreate([], ['quantity_on_hand' => 0]);
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 2;
        while (static::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    // ── Relations ─────────────────────────────────────────────

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->latest('id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function auditLogs(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // ── Scopes ────────────────────────────────────────────────

    /** Products a customer may see: published, not archived/deleted, in an active category. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereHas('category', fn (Builder $c) => $c->where('is_active', true)
                ->where(fn (Builder $p) => $p->whereNull('parent_id')
                    ->orWhereHas('parent', fn (Builder $pp) => $pp->where('is_active', true))));
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->whereHas('inventory', fn (Builder $i) => $i->whereRaw('quantity_on_hand > quantity_reserved'));
    }

    // ── Helpers ───────────────────────────────────────────────

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && ! $this->trashed();
    }

    public function isVisibleToCustomers(): bool
    {
        return $this->isPublished() && ($this->category?->isVisible() ?? false);
    }

    public function availableQuantity(): int
    {
        $inv = $this->inventory;

        return $inv ? max(0, $inv->quantity_on_hand - $inv->quantity_reserved) : 0;
    }

    public function inStock(): bool
    {
        return $this->availableQuantity() > 0;
    }

    /** Largest quantity a customer may put in the cart. */
    public function purchasableLimit(): int
    {
        $available = $this->availableQuantity();

        return $this->max_per_order ? min($available, $this->max_per_order) : $available;
    }

    public function getFormattedPriceAttribute(): string
    {
        return Money::format($this->price);
    }

    public function getPrimaryImageUrlAttribute(): ?string
    {
        $image = $this->relationLoaded('images') ? $this->images->first() : $this->images()->first();

        return $image?->url;
    }

    public function getUnitLabelAttribute(): string
    {
        return $this->pack_size ?: ('per '.($this->unit?->name ?? 'item'));
    }

    // ── Search (Meilisearch is a derived index; MySQL stays authoritative) ──

    public function shouldBeSearchable(): bool
    {
        $this->loadMissing('category.parent');

        return $this->isVisibleToCustomers();
    }

    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return static::withSearchRelations($query);
    }

    /** Eager loads and aggregates needed to build search documents without extra queries. */
    public static function withSearchRelations(Builder $query): Builder
    {
        return $query->with(['category.parent', 'unit', 'inventory', 'images'])
            ->withSum(['orderItems as paid_units_sold' => fn (Builder $q) => $q->whereHas('order', fn (Builder $o) => $o->where('payment_status', 'paid'))], 'quantity');
    }

    /** Units sold in paid orders (all time). */
    public function unitsSold(): int
    {
        if (array_key_exists('paid_units_sold', $this->attributes)) {
            return (int) $this->attributes['paid_units_sold'];
        }

        return (int) $this->orderItems()->whereHas('order', fn (Builder $o) => $o->where('payment_status', 'paid'))->sum('quantity');
    }

    public function isOnSale(): bool
    {
        return $this->compare_at_price && $this->compare_at_price > $this->price;
    }

    public function discountPercent(): int
    {
        return $this->isOnSale() ? (int) round(100 - $this->price / $this->compare_at_price * 100) : 0;
    }

    public function toSearchableArray(): array
    {
        $this->loadMissing(['category.parent', 'unit', 'inventory', 'images']);

        $categoryIds = array_values(array_filter([$this->category_id, $this->category?->parent_id]));
        $sold = $this->unitsSold();
        $engagement = \App\Services\SearchAnalytics::engagement([$this->id])[$this->id] ?? 0;

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'name_sw' => $this->name_sw,
            'compact_name' => preg_replace('/[^a-z0-9]/', '', Str::lower($this->name)),
            'brand' => $this->brand,
            'short_description' => $this->short_description,
            'description' => Str::limit(strip_tags((string) $this->description), 1000, ''),
            'category' => $this->category?->name,
            'category_sw' => $this->category?->name_sw,
            'parent_category' => $this->category?->parent?->name,
            'category_ids' => $categoryIds,
            'tags' => array_values($this->tags ?? []),
            'pack_size' => $this->pack_size,
            'unit' => $this->unit?->code,
            'price' => $this->price,
            'in_stock' => $this->inStock(),
            'is_featured' => $this->is_featured,
            'on_sale' => $this->isOnSale(),
            'discount_percent' => $this->discountPercent(),
            'sales_count' => $sold,
            // Sales weigh most; search clicks / add-to-carts (last 90 days) break ties.
            'popularity' => $sold * 5 + $engagement,
            // Numeric copies used by Meilisearch custom ranking (in-stock first, then featured).
            'stock_rank' => $this->inStock() ? 1 : 0,
            'featured_rank' => $this->is_featured ? 1 : 0,
            'created_at' => $this->created_at?->timestamp,
        ];
    }
}
