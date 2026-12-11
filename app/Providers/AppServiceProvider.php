<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Observers\CategoryObserver;
use App\Observers\ProductObserver;
use App\Services\CartService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Admin-panel password resets send the same branded email as the storefront.
        $this->app->bind(\Filament\Auth\Notifications\ResetPassword::class, \App\Notifications\StaffResetPassword::class);
    }

    public function boot(): void
    {
        // Hosted on HTTPS: every generated link/asset uses https:// (no mixed-content warnings).
        if (config('app.force_https')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Product::observe(ProductObserver::class);
        Category::observe(CategoryObserver::class);

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute(90)->by($r->ip()));
        RateLimiter::for('forms', fn (Request $r) => Limit::perMinute(6)->by($r->ip()));
        RateLimiter::for('cart', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));
        // GPS: sharing a pin / starting live sharing, live points (one every ~1.5 s at most), map feeds.
        RateLimiter::for('gps', fn (Request $r) => Limit::perMinute(12)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('gps-live', fn (Request $r) => Limit::perMinute(40)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('gps-feed', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));

        // Shared data for the storefront layout.
        View::composer('layouts.shop', function ($view) {
            $view->with('navCategories', Cache::remember('nav-categories', 300, fn () => Category::active()->roots()
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'name_sw', 'slug'])));
            $view->with('cartCount', app(CartService::class)->count());
        });
    }
}
