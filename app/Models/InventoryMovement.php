<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only stock ledger. Rows are never updated or deleted. */
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'received' => 'Stock received',
        'sold' => 'Sold',
        'adjustment' => 'Manual adjustment',
        'damaged' => 'Damaged / written off',
        'returned' => 'Customer return',
        'import' => 'Opening stock (import)',
    ];

    protected $fillable = ['product_id', 'type', 'quantity', 'balance_after', 'reason', 'reference', 'user_id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'balance_after' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Inventory movements are append-only.'));
        static::deleting(fn () => throw new \LogicException('Inventory movements are append-only.'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
