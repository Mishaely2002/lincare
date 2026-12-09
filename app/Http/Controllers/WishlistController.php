<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request)
    {
        $items = $request->user()->wishlistItems()->latest()
            ->with(['product.images', 'product.unit', 'product.inventory', 'product.category.parent'])->get()
            ->filter(fn ($i) => $i->product?->isVisibleToCustomers());

        return view('account.wishlist', ['items' => $items]);
    }

    public function toggle(Request $request, Product $product)
    {
        abort_unless($product->isVisibleToCustomers(), 404);

        $existing = $request->user()->wishlistItems()->where('product_id', $product->id)->first();
        if ($existing) {
            $existing->delete();

            return back()->with('status', "{$product->name} removed from your wishlist.");
        }

        $request->user()->wishlistItems()->create(['product_id' => $product->id]);

        return back()->with('status', "{$product->name} saved to your wishlist.");
    }
}
