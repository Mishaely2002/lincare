<?php

namespace App\Http\Controllers;

use App\Exceptions\CartException;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private CartService $cart) {}

    public function show()
    {
        $result = $this->cart->revalidate();

        return view('shop.cart', $result + [
            'issuesNow' => $result['issues'],
            'delivery' => \App\Services\DeliveryPricing::progress((int) $result['subtotal']),
        ]);
    }

    /**
     * "Proceed to checkout" from the cart. Guests are sent to sign in or
     * register first (auth middleware keeps this URL as the intended one and
     * the guest cart is merged on sign-in); everyone lands on their account
     * dashboard, where they confirm the order, request delivery and pay.
     */
    public function continue()
    {
        return redirect()->to(route('account.dashboard').'#your-cart');
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'sq' => ['nullable', 'string', 'max:100'],   // the search that led here (analytics only)
        ]);

        $product = Product::visible()->find($data['product_id']);
        if (! $product) {
            return $this->respond($request, false, 'This product is not available.');
        }

        try {
            $this->cart->add($product, (int) ($data['quantity'] ?? 1));
        } catch (CartException $e) {
            return $this->respond($request, false, $e->getMessage());
        }

        // Customer Care: first cart activity of a signed-in customer each day.
        $user = $request->user();
        if ($user && ! $user->isStaff()) {
            app(\App\Services\Notifications\NotificationCenter::class)->record('cart.activity', 'user:'.$user->id.':'.now()->toDateString(),
                subject: $user, data: ['product' => $product->name, 'quantity' => (int) ($data['quantity'] ?? 1)]);
        }

        if (filled($data['sq'] ?? null)) {
            rescue(fn () => \App\Services\SearchAnalytics::recordCartAdd($data['sq'], $product->id), report: false);
        }

        return $this->respond($request, true, "{$product->name} added to your cart.");
    }

    public function update(Request $request, CartItem $item)
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:999']]);

        try {
            $this->cart->update($item, (int) $data['quantity']);
        } catch (CartException $e) {
            return $this->respond($request, false, $e->getMessage());
        }

        return $this->respond($request, true, 'Cart updated.');
    }

    public function remove(Request $request, CartItem $item)
    {
        $this->cart->remove($item);

        return $this->respond($request, true, 'Item removed from your cart.');
    }

    private function respond(Request $request, bool $ok, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message, 'count' => $this->cart->count()], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'status' : 'error', $message);
    }
}
