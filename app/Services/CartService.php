<?php

namespace App\Services;

use App\Exceptions\CartException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Server-side cart. Every quantity and price is checked against MySQL;
 * nothing the browser sends about price is trusted.
 */
class CartService
{
    public const SESSION_KEY = 'cart_token';

    public function __construct(private Session $session) {}

    /** The cart for the signed-in user, or the guest cart tied to this session (created on demand). */
    public function current(?User $user = null, bool $create = true): ?Cart
    {
        $user ??= auth()->user();

        if ($user) {
            return $create ? Cart::firstOrCreate(['user_id' => $user->id]) : Cart::where('user_id', $user->id)->first();
        }

        $token = $this->session->get(self::SESSION_KEY);
        if (! $token) {
            if (! $create) {
                return null;
            }
            $token = (string) Str::uuid();
            $this->session->put(self::SESSION_KEY, $token);
        }

        return $create ? Cart::firstOrCreate(['session_id' => $token]) : Cart::where('session_id', $token)->first();
    }

    public function count(): int
    {
        return (int) ($this->current(create: false)?->items()->sum('quantity') ?? 0);
    }

    public function add(Product $product, int $quantity = 1): CartItem
    {
        if ($quantity < 1) {
            throw new CartException('Quantity must be at least 1.');
        }

        $product->loadMissing(['category.parent', 'inventory']);
        $this->assertPurchasable($product);

        $cart = $this->current();

        return DB::transaction(function () use ($cart, $product, $quantity) {
            $item = $cart->items()->where('product_id', $product->id)->lockForUpdate()->first();
            $newQty = ($item?->quantity ?? 0) + $quantity;

            $this->assertQuantity($product, $newQty);

            if ($item) {
                $item->update(['quantity' => $newQty, 'unit_price' => $product->price]);

                return $item;
            }

            return $cart->items()->create([
                'product_id' => $product->id,
                'quantity' => $newQty,
                'unit_price' => $product->price,
            ]);
        });
    }

    public function update(CartItem $item, int $quantity): ?CartItem
    {
        $this->assertOwned($item);

        if ($quantity <= 0) {
            $item->delete();

            return null;
        }

        $product = Product::with(['category.parent', 'inventory'])->find($item->product_id);
        if (! $product) {
            $item->delete();
            throw new CartException('This product is no longer available and was removed from your cart.');
        }

        $this->assertPurchasable($product);
        $this->assertQuantity($product, $quantity);
        $item->update(['quantity' => $quantity, 'unit_price' => $product->price]);

        return $item;
    }

    public function remove(CartItem $item): void
    {
        $this->assertOwned($item);
        $item->delete();
    }

    /** Move guest cart lines into the user's cart after sign-in. */
    public function mergeGuestCartInto(User $user, ?string $guestToken): void
    {
        if (! $guestToken) {
            return;
        }

        $guest = Cart::where('session_id', $guestToken)->with('items')->first();
        if (! $guest) {
            return;
        }

        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        DB::transaction(function () use ($guest, $cart) {
            foreach ($guest->items as $line) {
                $product = Product::with(['category.parent', 'inventory'])->find($line->product_id);
                if (! $product || ! $product->isVisibleToCustomers()) {
                    continue;
                }
                $existing = $cart->items()->where('product_id', $line->product_id)->first();
                $qty = min(($existing?->quantity ?? 0) + $line->quantity, max(1, $product->purchasableLimit()));
                $cart->items()->updateOrCreate(
                    ['product_id' => $line->product_id],
                    ['quantity' => $qty, 'unit_price' => $product->price],
                );
            }
            $guest->delete();
        });
    }

    /**
     * Revalidate every line against current MySQL data. Fixes stale prices and
     * over-quantities in place and reports what changed.
     *
     * @return array{items: \Illuminate\Support\Collection, subtotal: int, issues: list<string>, ok: bool}
     */
    public function revalidate(?Cart $cart = null): array
    {
        $cart ??= $this->current(create: false);
        $issues = [];

        if (! $cart) {
            return ['items' => collect(), 'subtotal' => 0, 'issues' => [], 'ok' => false];
        }

        $items = $cart->items()->with(['product.category.parent', 'product.inventory', 'product.images', 'product.unit'])->get();

        foreach ($items as $key => $item) {
            $product = $item->product;

            if (! $product || ! $product->isVisibleToCustomers()) {
                $issues[] = ($product?->name ?? 'A product').' is no longer available and was removed from your cart.';
                $item->delete();
                $items->forget($key);
                continue;
            }

            $limit = $product->purchasableLimit();
            if ($limit < 1) {
                $issues[] = "{$product->name} is out of stock and was removed from your cart.";
                $item->delete();
                $items->forget($key);
                continue;
            }

            if ($item->quantity > $limit) {
                $issues[] = "Only {$limit} of {$product->name} can be added to the cart; your quantity was reduced.";
                $item->quantity = $limit;
            }

            if ($item->unit_price !== $product->price) {
                $issues[] = "The price of {$product->name} changed from ".\App\Support\Money::format($item->unit_price).' to '.$product->formatted_price.'.';
                $item->unit_price = $product->price;
            }

            if ($item->isDirty()) {
                $item->save();
            }
        }

        $items = $items->values();
        $subtotal = (int) $items->sum(fn (CartItem $i) => $i->unit_price * $i->quantity);

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'issues' => $issues,
            'ok' => $issues === [] && $items->isNotEmpty(),
        ];
    }

    private function assertPurchasable(Product $product): void
    {
        if (! $product->isVisibleToCustomers()) {
            throw new CartException('This product is not available.');
        }
        if (! $product->inStock()) {
            throw new CartException("{$product->name} is out of stock.");
        }
    }

    private function assertQuantity(Product $product, int $quantity): void
    {
        $limit = $product->purchasableLimit();
        if ($quantity > $limit) {
            throw new CartException("You can add at most {$limit} of {$product->name} to the cart.");
        }
    }

    private function assertOwned(CartItem $item): void
    {
        $cart = $this->current(create: false);
        if (! $cart || $item->cart_id !== $cart->id) {
            abort(403);
        }
    }
}
