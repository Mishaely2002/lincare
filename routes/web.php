<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\RiderController;
use App\Http\Middleware\EnsureRider;
use App\Http\Controllers\ProductInquiryController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// ── Lin Care Home company site ─────────────────────────────────
Route::view('/', 'home')->name('home');
Route::get('/request', [ServiceRequestController::class, 'create'])->name('service-request.create');
Route::post('/request', [ServiceRequestController::class, 'store'])->middleware('throttle:forms')->name('service-request.store');

// ── LinCare Supermarket ────────────────────────────────────────
Route::prefix('supermarket')->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('shop.home');
    Route::get('/products', [ShopController::class, 'catalogue'])->middleware('throttle:search')->name('shop.catalogue');
    Route::get('/category/{category:slug}', [ShopController::class, 'category'])->middleware('throttle:search')->name('shop.category');
    Route::get('/product/{slug}', [ShopController::class, 'product'])->name('shop.product');
Route::middleware('throttle:forms')->post('/product/{product}/inquiry', [ProductInquiryController::class, 'store'])->name('product.inquiry');
    Route::get('/search/suggest', [ShopController::class, 'suggest'])->middleware('throttle:search')->name('shop.suggest');
});

Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
// Cart → sign in / register → account dashboard (confirm order, request delivery, pay).
Route::get('/cart/continue', [CartController::class, 'continue'])->middleware('auth')->name('cart.continue');
Route::middleware('throttle:cart')->group(function () {
    Route::post('/cart/items', [CartController::class, 'add'])->name('cart.add');
    Route::patch('/cart/items/{item}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/cart/items/{item}', [CartController::class, 'remove'])->name('cart.remove');
});

// ── Checkout (sign-in required; the guest cart is merged on sign-in) ──
Route::middleware('auth')->group(function () {
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
    Route::get('/checkout/review', [CheckoutController::class, 'review'])->name('checkout.review');
    Route::post('/checkout/place', [CheckoutController::class, 'place'])->middleware('throttle:checkout')->name('checkout.place');
});

// ── ClickPesa ───────────────────────────────────────────────────
// Webhook is CSRF-exempt (webhooks/*) and only triggers a server-side status query.
Route::post('/webhooks/clickpesa', [PaymentController::class, 'webhook'])->middleware('throttle:120,1')->name('payments.clickpesa.webhook');
Route::get('/payments/clickpesa/return', [PaymentController::class, 'return'])->name('payments.clickpesa.return');

// ── My Orders ───────────────────────────────────────────────────
Route::middleware('auth')->prefix('account/orders')->name('account.orders.')->group(function () {
    Route::get('/', [OrderController::class, 'index'])->name('index');
    Route::get('/{order}', [OrderController::class, 'show'])->name('show');
    Route::post('/{order}/pay', [PaymentController::class, 'pay'])->middleware('throttle:checkout')->name('pay');
    Route::get('/{order}/payment', [PaymentController::class, 'status'])->name('payment');
    Route::get('/{order}/payment/poll', [PaymentController::class, 'poll'])->middleware('throttle:30,1')->name('payment.poll');
    Route::post('/{order}/received', [OrderController::class, 'confirmReceipt'])->name('received');
    Route::post('/{order}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:forms')->name('cancel');
});

// ── Rider dashboard (assigned orders only) ─────────────────────
Route::middleware(['auth', EnsureRider::class])->prefix('rider')->name('rider.')->group(function () {
    Route::get('/', [RiderController::class, 'index'])->name('index');
    Route::get('/history', [RiderController::class, 'history'])->name('history');
    Route::get('/orders/{order}', [RiderController::class, 'show'])->name('show');
    Route::post('/orders/{order}/start', [RiderController::class, 'start'])->name('start');
    Route::post('/orders/{order}/delivered', [RiderController::class, 'deliver'])->middleware('throttle:10,1')->name('deliver');
    Route::post('/orders/{order}/failed', [RiderController::class, 'failed'])->name('failed');
});
Route::get('/supermarket/offers', [ShopController::class, 'offers'])->name('shop.offers');
Route::get('/supermarket/brands', [ShopController::class, 'brands'])->name('shop.brands');

// ── Customer authentication ───────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:forms');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:forms')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:forms')->name('password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ── Customer account ──────────────────────────────────────────
Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::get('/', [AccountController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
    Route::put('/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
    Route::put('/password', [AccountController::class, 'updatePassword'])->name('password.update');
    Route::delete('/', [AccountController::class, 'destroy'])->name('destroy');

    Route::get('/addresses', [AccountController::class, 'addresses'])->name('addresses');
    Route::get('/addresses/new', [AccountController::class, 'createAddress'])->name('addresses.create');
    Route::post('/addresses', [AccountController::class, 'storeAddress'])->name('addresses.store');
    Route::get('/addresses/{address}/edit', [AccountController::class, 'editAddress'])->name('addresses.edit');
    Route::put('/addresses/{address}', [AccountController::class, 'updateAddress'])->name('addresses.update');
    Route::delete('/addresses/{address}', [AccountController::class, 'destroyAddress'])->name('addresses.destroy');

    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist');
    Route::post('/wishlist/{product}', [WishlistController::class, 'toggle'])->name('wishlist.toggle');
});

// Daily management report preview (administrators only; same HTML as the email).
Route::get('/staff/reports/daily/{date}', \App\Http\Controllers\Admin\DailyReportPreviewController::class)
    ->middleware(['auth', 'can:settings.manage'])->where('date', '\d{4}-\d{2}-\d{2}')->name('reports.daily.preview');
Route::get('/staff/emails/{log}/preview', \App\Http\Controllers\Admin\EmailPreviewController::class)
    ->middleware(['auth', 'can:settings.manage'])->whereNumber('log')->name('emails.preview');
