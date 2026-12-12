<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InventoryService
{
    private const INBOUND = ['received', 'returned', 'import'];
    private const OUTBOUND = ['sold', 'damaged'];

    public function record(Product $product, string $type, int $quantity, ?string $reason = null, ?User $user = null, ?string $reference = null): InventoryMovement
    {
        if (! array_key_exists($type, InventoryMovement::TYPES)) {
            throw new InvalidArgumentException("Unknown movement type [$type].");
        }

        if ($quantity === 0) {
            throw new InvalidArgumentException('Quantity must not be zero.');
        }

        if (in_array($type, ['adjustment', 'damaged'], true) && blank($reason)) {
            throw new InvalidArgumentException('A reason is required for manual adjustments and write-offs.');
        }

        $delta = match (true) {
            in_array($type, self::INBOUND, true) => abs($quantity),
            in_array($type, self::OUTBOUND, true) => -abs($quantity),
            default => $quantity,
        };

        $movement = DB::transaction(function () use ($product, $type, $delta, $reason, $user, $reference) {
            Inventory::firstOrCreate(['product_id' => $product->id], ['quantity_on_hand' => 0]);

            $inventory = Inventory::where('product_id', $product->id)->lockForUpdate()->firstOrFail();

            $newBalance = $inventory->quantity_on_hand + $delta;

            if ($newBalance < 0) {
                throw new InvalidArgumentException("Insufficient stock: {$inventory->quantity_on_hand} on hand, cannot remove ".abs($delta).'.');
            }

            if ($newBalance < $inventory->quantity_reserved) {
                throw new InvalidArgumentException("This change would leave less stock than is reserved for orders ({$inventory->quantity_reserved}).");
            }

            $inventory->update(['quantity_on_hand' => $newBalance]);

            return InventoryMovement::create([
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => $delta,
                'balance_after' => $newBalance,
                'reason' => $reason,
                'reference' => $reference,
                'user_id' => $user?->id ?? auth()->id(),
            ]);
        });

        AuditLogger::log('inventory.'.$type, $product, null, [
            'quantity' => $movement->quantity,
            'balance_after' => $movement->balance_after,
            'reason' => $reason,
        ]);

        $product->unsetRelation('inventory');
        if ($product->shouldBeSearchable()) {
            $product->searchable();
        }

        return $movement;
    }

    public function reserve(Product $product, int $quantity): void
    {
        DB::transaction(function () use ($product, $quantity) {
            $inventory = Inventory::where('product_id', $product->id)->lockForUpdate()->first();
            $available = $inventory ? $inventory->quantity_on_hand - $inventory->quantity_reserved : 0;

            if (! $inventory || $available < $quantity) {
                throw new InvalidArgumentException("Only ".max(0, $available)." of {$product->name} are available now.");
            }

            $inventory->increment('quantity_reserved', $quantity);
        });
        $this->refreshIndex($product);
    }

    public function release(Product $product, int $quantity): void
    {
        DB::transaction(function () use ($product, $quantity) {
            $inventory = Inventory::where('product_id', $product->id)->lockForUpdate()->first();
            if ($inventory) {
                $inventory->update(['quantity_reserved' => max(0, $inventory->quantity_reserved - $quantity)]);
            }
        });
        $this->refreshIndex($product);
    }

    public function fulfil(Product $product, int $quantity, string $reference): void
    {
        DB::transaction(function () use ($product, $quantity, $reference) {
            Inventory::firstOrCreate(['product_id' => $product->id], ['quantity_on_hand' => 0]);
            $inventory = Inventory::where('product_id', $product->id)->lockForUpdate()->firstOrFail();

            $newBalance = max(0, $inventory->quantity_on_hand - $quantity);
            $inventory->update([
                'quantity_on_hand' => $newBalance,
                'quantity_reserved' => max(0, $inventory->quantity_reserved - $quantity),
            ]);

            InventoryMovement::create([
                'product_id' => $product->id,
                'type' => 'sold',
                'quantity' => -$quantity,
                'balance_after' => $newBalance,
                'reason' => 'Order dispatched',
                'reference' => $reference,
                'user_id' => auth()->id(),
            ]);
        });
        $this->refreshIndex($product);
    }

    private function refreshIndex(Product $product): void
    {
        $product->unsetRelation('inventory');
        rescue(fn () => $product->shouldBeSearchable() ? $product->searchable() : null, report: false);
    }

    public function setCount(Product $product, int $counted, string $reason, ?User $user = null): ?InventoryMovement
    {
        $current = (int) ($product->inventory()->value('quantity_on_hand') ?? 0);
        $diff = $counted - $current;

        return $diff === 0 ? null : $this->record($product, 'adjustment', $diff, $reason, $user);
    }
}
