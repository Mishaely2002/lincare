<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\ProductSearch;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index()
    {
        $with = ['images', 'unit', 'inventory', 'category'];
        $onOffer = fn () => Product::visible()->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price');

        // Cart summary (read-only: prices are re-checked at checkout, never here).
        $cart = app(\App\Services\CartService::class)->current(create: false);
        $cartItems = $cart ? $cart->items()->with(['product.images'])->latest('id')->get()->filter(fn ($i) => $i->product) : collect();
        $cartSubtotal = (int) $cartItems->sum(fn ($i) => $i->unit_price * $i->quantity);

        return view('shop.index', [
            'promotions' => Promotion::current()->limit(3)->get(),
            'categories' => Category::active()->roots()->orderBy('sort_order')->orderBy('name')->get(),
            'offers' => $onOffer()->with($with)->orderByRaw('(compare_at_price - price) / compare_at_price DESC')->limit(4)->get(),
            // Only advertise a discount that really exists in the catalogue.
            'maxDiscount' => (int) floor((float) $onOffer()->selectRaw('MAX((compare_at_price - price) / compare_at_price) AS d')->value('d') * 100),
            'featured' => Product::visible()->where('is_featured', true)->with($with)->latest('published_at')->limit(8)->get(),
            'newest' => Product::visible()->with($with)->latest('published_at')->limit(8)->get(),
            'bestSellers' => collect(),
            'cartItems' => $cartItems,
            'cartSubtotal' => $cartSubtotal,
            'freeThreshold' => \App\Models\Setting::int('free_delivery_threshold'),
            'defaultFee' => \App\Models\Setting::int('default_delivery_fee'),
        ]);
    }

    public function catalogue(Request $request, ProductSearch $search, ?Category $category = null)
    {
        if ($category && ! $category->isVisible()) {
            abort(404);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:20'],
            'on_sale' => ['nullable', 'boolean'],
        ]);

        // A ?category= filter on the general catalogue page.
        if (! $category && filled($filters['category'] ?? null)) {
            $category = Category::where('slug', $filters['category'])->first();
            if ($category && ! $category->isVisible()) {
                $category = null;
            }
        }

        $products = $search->search($filters['q'] ?? null, [
            'category' => $category,
            'min_price' => $filters['min_price'] ?? null,
            'max_price' => $filters['max_price'] ?? null,
            'in_stock' => (bool) ($filters['in_stock'] ?? false),
            'on_sale' => (bool) ($filters['on_sale'] ?? false),
            'brand' => $filters['brand'] ?? null,
            'unit' => $filters['unit'] ?? null,
        ], $filters['sort'] ?? 'relevance');

        // Search insights: count real searches (first page only, not filter/paging clicks).
        if (filled($filters['q'] ?? null) && $products->currentPage() === 1) {
            rescue(fn () => \App\Models\SearchTerm::record($filters['q'], $products->total()), report: false);
        }

        $refine = collect();
        if ($search->categoryCounts && ! $category) {
            $names = Category::whereIn('id', array_keys($search->categoryCounts))->active()
                ->with('parent:id,is_active')->get(['id', 'name', 'slug', 'parent_id', 'is_active']);
            $refine = $names->filter(fn ($c) => $c->isVisible())
                ->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'count' => $search->categoryCounts[$c->id] ?? 0])
                ->sortByDesc('count')->take(8)->values();
        }

        // Nothing found: AI "closest matches" (when semantic search is on), else featured products.
        $suggestions = collect();
        $aiSuggestions = false;
        if ($products->isEmpty() && filled($filters['q'] ?? null)) {
            $suggestions = $search->aiMatches($filters['q'], 8);
            $aiSuggestions = $suggestions->isNotEmpty();
            if (! $aiSuggestions) {
                $suggestions = Product::visible()->with(['images', 'unit', 'inventory', 'category'])
                    ->where('is_featured', true)->limit(4)->get();
            }
        }

        return view('shop.catalogue', [
            'products' => $products,
            'category' => $category,
            'subcategories' => $category ? ($category->parent_id ? $category->parent->children()->active()->get() : $category->children()->active()->get()) : collect(),
            'filters' => $filters,
            'sorts' => ProductSearch::SORTS,
            'suggestions' => $suggestions,
            'aiSuggestions' => $aiSuggestions,
            'refine' => $refine,
            'facets' => $search->facets,
            'priceStats' => $search->priceStats,
            'highlights' => $search->highlights,
            'units' => \App\Models\Unit::pluck('name', 'code'),
        ]);
    }

    /** Products currently on offer (a previous price above the current price). */
    public function offers()
    {
        return view('shop.offers', [
            'products' => Product::visible()->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price')
                ->with(['images', 'unit', 'inventory', 'category'])
                ->orderByRaw('(compare_at_price - price) / compare_at_price DESC')->paginate(24),
        ]);
    }

    /** Brands that have customer-visible products. */
    public function brands()
    {
        return view('shop.brands', [
            'brands' => Product::visible()->whereNotNull('brand')->where('brand', '!=', '')
                ->selectRaw('brand, COUNT(*) as products')->groupBy('brand')->orderBy('brand')->get(),
        ]);
    }

    public function category(Request $request, ProductSearch $search, Category $category)
    {
        return $this->catalogue($request, $search, $category);
    }

    public function product(Request $request, ProductSearch $search, string $slug)
    {
        $product = Product::visible()->where('slug', $slug)
            ->with(['images', 'unit', 'inventory', 'category.parent'])->firstOrFail();

        // Opened from search results: count the click (search-to-product conversion).
        $searchTerm = \App\Services\SearchAnalytics::normalize($request->query('sq'));
        if ($searchTerm) {
            rescue(fn () => \App\Services\SearchAnalytics::recordClick($searchTerm, $product->id), report: false);
        }

        // Sold out: offer in-stock alternatives first; otherwise similar products.
        $alternatives = $product->inStock() ? collect() : $search->alternatives($product, 4);
        $related = $search->similar($product, 4)->whereNotIn('id', $alternatives->pluck('id'))->values();

        return view('shop.product', [
            'product' => $product,
            'related' => $related,
            'alternatives' => $alternatives,
            'searchTerm' => $searchTerm,
            'inWishlist' => auth()->check() && auth()->user()->wishlistItems()->where('product_id', $product->id)->exists(),
        ]);
    }

    public function suggest(Request $request, ProductSearch $search)
    {
        $q = (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');

        return response()->json($search->suggest($q))
            ->header('Cache-Control', 'private, max-age=30');
    }
}
