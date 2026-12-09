<?php

namespace App\Http\Controllers;

use App\Models\CustomerAddress;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CartService;
use App\Services\DeliveryPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    /**
     * Customer hub: the cart ready to confirm (request delivery → pay with
     * ClickPesa), orders still awaiting payment, a live tracker for the
     * current order, and smart shortcuts (buy again, picks, wishlist deals).
     * Everything is read from MySQL; payment state only changes via ClickPesa.
     */
    public function dashboard(Request $request, CartService $cart)
    {
        $user = $request->user();
        $productWith = ['category', 'inventory', 'images', 'unit'];

        // Cart (prices/stock re-checked; a guest cart was merged at sign-in).
        $cartResult = $cart->revalidate();
        $cartSubtotal = (int) $cartResult['subtotal'];

        // Orders still waiting for payment (window open) → "Complete payment".
        $awaitingPayment = $user->orders()->where('status', 'pending_payment')->where('payment_status', '!=', 'paid')
            ->with(['items', 'payments'])->latest()->get()->filter->paymentWindowOpen()->values();

        // The most recent order that is paid and on its way.
        $activeOrder = $user->orders()
            ->whereIn('status', ['awaiting_customer_care_confirmation', 'confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery', 'delivered'])
            ->with('items')->latest()->first();

        // Buy again: products this customer has paid for, most-bought first.
        $boughtCounts = OrderItem::query()
            ->whereHas('order', fn ($query) => $query->where('user_id', $user->id)->whereIn('payment_status', ['paid', 'refunded']))
            ->whereNotNull('product_id')
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS qty')
            ->orderByDesc('qty')->limit(12)->pluck('qty', 'product_id');
        $buyAgain = Product::visible()->with($productWith)->whereIn('id', $boughtCounts->keys())->get()
            ->sortByDesc(fn ($p) => $boughtCounts[$p->id] ?? 0)->take(3)->values();

        // Picks: from the categories they buy or save most, not yet bought.
        $wishlistProductIds = $user->wishlistItems()->pluck('product_id');
        $categoryIds = Product::whereIn('id', $boughtCounts->keys()->merge($wishlistProductIds))->pluck('category_id')->unique();
        $exclude = $boughtCounts->keys()->merge($wishlistProductIds)->merge($cartResult['items']->pluck('product_id'));
        $picks = Product::visible()->inStock()->with($productWith)
            ->when($categoryIds->isNotEmpty(), fn ($query) => $query->whereIn('category_id', $categoryIds))
            ->whereNotIn('id', $exclude)
            ->orderByRaw('CASE WHEN compare_at_price > price THEN 0 ELSE 1 END')->latest()
            ->limit(3)->get();

        // Wishlist items that are now on offer or running low.
        $wishlistDeals = Product::visible()->with($productWith)->whereIn('id', $wishlistProductIds)->get()
            ->filter(fn ($p) => ($p->compare_at_price && $p->compare_at_price > $p->price)
                || ($p->availableQuantity() > 0 && $p->availableQuantity() <= ($p->inventory?->low_stock_threshold ?? 0)))
            ->take(3)->values();

        $paidOrders = $user->orders()->where('payment_status', 'paid');

        return view('account.dashboard', [
            'user' => $user,
            'cartItems' => $cartResult['items'],
            'cartSubtotal' => $cartSubtotal,
            'cartIssues' => $cartResult['issues'],
            'delivery' => DeliveryPricing::progress($cartSubtotal),
            'defaultFee' => Setting::int('default_delivery_fee'),
            'defaultAddress' => $user->addresses()->orderByDesc('is_default')->latest()->first(),
            'awaitingPayment' => $awaitingPayment,
            'activeOrder' => $activeOrder,
            'buyAgain' => $buyAgain,
            'picks' => $picks,
            'wishlistDeals' => $wishlistDeals,
            'addressCount' => $user->addresses()->count(),
            'wishlistCount' => $wishlistProductIds->count(),
            'recentOrders' => $user->orders()->withCount('items')->latest()->limit(5)->get(),
            'orderCount' => $user->orders()->count(),
            'pendingOrders' => $user->orders()->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'totalSpent' => (int) (clone $paidOrders)->sum('total'),
            'freeDeliveries' => (clone $paidOrders)->where('delivery_fee', 0)->count(),
        ]);
    }

    public function profile(Request $request)
    {
        return view('account.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/'],
        ]);
        $user->update($data);

        return back()->with('status', 'Your profile has been updated.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Your password has been changed.');
    }

    public function destroy(Request $request)
    {
        $request->validate(['password_delete' => ['required', 'current_password']], [
            'password_delete.current_password' => 'The password is incorrect.',
        ]);

        $user = $request->user();
        abort_if($user->isStaff(), 403, 'Staff accounts are managed by an administrator.');

        Auth::logout();
        DB::transaction(fn () => $user->delete()); // addresses, cart and wishlist cascade
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('shop.home')->with('status', 'Your account and saved details have been deleted.');
    }

    // ── Addresses ─────────────────────────────────────────────

    public function addresses(Request $request)
    {
        return view('account.addresses', [
            'addresses' => $request->user()->addresses()->orderByDesc('is_default')->latest()->get(),
        ]);
    }

    public function createAddress()
    {
        return view('account.address-form', ['address' => new CustomerAddress(['label' => 'Home'])]);
    }

    public function storeAddress(Request $request)
    {
        $data = $this->validateAddress($request);
        $user = $request->user();
        $makeDefault = $request->boolean('is_default') || ! $user->addresses()->exists();

        DB::transaction(function () use ($user, $data, $makeDefault) {
            if ($makeDefault) {
                $user->addresses()->update(['is_default' => false]);
            }
            $user->addresses()->create($data + ['is_default' => $makeDefault]);
        });

        return redirect()->route('account.addresses')->with('status', 'Address saved.');
    }

    public function editAddress(Request $request, CustomerAddress $address)
    {
        $this->authorizeAddress($request, $address);

        return view('account.address-form', ['address' => $address]);
    }

    public function updateAddress(Request $request, CustomerAddress $address)
    {
        $this->authorizeAddress($request, $address);
        $data = $this->validateAddress($request);

        DB::transaction(function () use ($request, $address, $data) {
            if ($request->boolean('is_default')) {
                $request->user()->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
                $data['is_default'] = true;
            }
            $address->update($data);
        });

        return redirect()->route('account.addresses')->with('status', 'Address updated.');
    }

    public function destroyAddress(Request $request, CustomerAddress $address)
    {
        $this->authorizeAddress($request, $address);
        $address->delete();

        return redirect()->route('account.addresses')->with('status', 'Address removed.');
    }

    private function authorizeAddress(Request $request, CustomerAddress $address): void
    {
        abort_unless($address->user_id === $request->user()->id, 404);
    }

    private function validateAddress(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/'],
            'district' => ['required', 'string', 'max:100'],
            'ward' => ['required', 'string', 'max:100'],
            'street' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ], [
            'phone.regex' => 'Enter a valid phone number, e.g. 0712 345 678.',
            'latitude.required_with' => 'Place the pin on the map again.',
        ]);

        if (isset($data['latitude'])) {
            $data['latitude'] = round((float) $data['latitude'], 7);
            $data['longitude'] = round((float) $data['longitude'], 7);
        }

        return $data;
    }
}
