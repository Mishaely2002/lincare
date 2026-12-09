@extends('layouts.shop')

@php
    $q = $filters['q'] ?? null;
    $heading = $category ? $category->name : ($q ? 'Results for “'.$q.'”' : 'All products');
    $baseUrl = $category ? route('shop.category', $category->slug) : route('shop.catalogue');
    $brand = $filters['brand'] ?? null;
    $unit = $filters['unit'] ?? null;
    // URL of the current listing with one filter changed (null removes it).
    $with = fn (array $change) => $baseUrl.'?'.http_build_query(array_filter(array_merge(
        \Illuminate\Support\Arr::only($filters, ['q', 'sort', 'min_price', 'max_price', 'in_stock', 'on_sale', 'brand', 'unit']),
        $change
    ), fn ($v) => $v !== null && $v !== '' && $v !== false));
    $activeCount = collect(['min_price', 'max_price', 'in_stock', 'on_sale', 'brand', 'unit'])->filter(fn ($k) => filled($filters[$k] ?? null))->count();
@endphp

@section('title', $heading)

@section('content')
<div class="container-site py-8" data-live-results>
    <nav class="text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('shop.home') }}" class="hover:text-brand">Supermarket</a>
        @if ($category?->parent)
            <span aria-hidden="true"> / </span><a href="{{ route('shop.category', $category->parent->slug) }}" class="hover:text-brand">{{ $category->parent->name }}</a>
        @endif
        @if ($category)<span aria-hidden="true"> / </span><span class="text-deep">{{ $category->name }}</span>@endif
    </nav>

    <div class="mt-3 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl sm:text-4xl">{{ $heading }}</h1>
            @if ($category?->name_sw)<p class="mt-1 text-muted">{{ $category->name_sw }}</p>@endif
            <p class="mt-1 text-sm text-muted" aria-live="polite">{{ number_format($products->total()) }} {{ Str::plural('product', $products->total()) }}</p>
        </div>
        {{-- Sort is also available here on small screens, above the results. --}}
        <form method="GET" action="{{ $baseUrl }}" class="lc-sort-top" aria-label="Sort products">
            @foreach (\Illuminate\Support\Arr::only($filters, ['q', 'min_price', 'max_price', 'in_stock', 'on_sale', 'brand', 'unit']) as $k => $v)
                @if (filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <label for="sort-top" class="sr-only">Sort by</label>
            <select id="sort-top" name="sort" class="field" data-autosubmit>
                @foreach ($sorts as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['sort'] ?? 'relevance') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if ($subcategories->isNotEmpty())
        <ul class="mt-5 flex flex-wrap gap-2">
            @foreach ($subcategories as $sub)
                <li><a href="{{ route('shop.category', $sub->slug) }}" @class(['badge px-3.5 py-1.5 text-sm', 'bg-brand text-white' => $category?->id === $sub->id, 'badge-brand hover:bg-brand-100' => $category?->id !== $sub->id])>{{ $sub->name }}</a></li>
            @endforeach
        </ul>
    @endif

    {{-- Active filters as removable chips --}}
    @if ($activeCount)
        <ul class="lc-chips mt-5" aria-label="Active filters">
            @if ($brand)<li><a href="{{ $with(['brand' => null]) }}" class="lc-chip">Brand: {{ $brand }} <span aria-hidden="true">×</span><span class="sr-only">remove</span></a></li>@endif
            @if ($unit)<li><a href="{{ $with(['unit' => null]) }}" class="lc-chip">Size: {{ $units[$unit] ?? $unit }} <span aria-hidden="true">×</span><span class="sr-only">remove</span></a></li>@endif
            @if (! empty($filters['on_sale']))<li><a href="{{ $with(['on_sale' => null]) }}" class="lc-chip">On offer <span aria-hidden="true">×</span></a></li>@endif
            @if (! empty($filters['in_stock']))<li><a href="{{ $with(['in_stock' => null]) }}" class="lc-chip">In stock <span aria-hidden="true">×</span></a></li>@endif
            @if (filled($filters['min_price'] ?? null) || filled($filters['max_price'] ?? null))
                <li><a href="{{ $with(['min_price' => null, 'max_price' => null]) }}" class="lc-chip">Price {{ number_format((int) ($filters['min_price'] ?? 0)) }}–{{ filled($filters['max_price'] ?? null) ? number_format((int) $filters['max_price']) : '∞' }} <span aria-hidden="true">×</span></a></li>
            @endif
            <li><a href="{{ $baseUrl }}{{ $q ? '?q='.urlencode($q) : '' }}" class="lc-chip lc-chip--clear">Clear all</a></li>
        </ul>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[240px_1fr]">
        {{-- Filters --}}
        <aside class="space-y-4 lg:sticky lg:top-44 lg:self-start">
            {{-- Open by default (works without JS); app.js folds it on phones when no filter is active. --}}
            <details class="lc-filters card" open data-fold-mobile="{{ $activeCount ? 0 : 1 }}">
                <summary class="lc-filters__toggle lg:hidden"><x-lc-icon name="filter" class="size-4" /> Filters @if ($activeCount)<span class="badge-brand badge">{{ $activeCount }}</span>@endif</summary>
                <div class="lc-filters__body space-y-5 p-5">
                    @if ($refine->isNotEmpty())
                        <nav aria-label="Refine by category">
                            <h2 class="text-base tracking-tight">Category</h2>
                            <ul class="mt-2 text-sm">
                                @foreach ($refine as $r)
                                    <li>
                                        <a href="{{ route('shop.category', ['category' => $r['slug'], 'q' => $q]) }}" class="lc-facet">
                                            <span class="truncate">{{ $r['name'] }}</span><span class="lc-facet__n">{{ $r['count'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </nav>
                    @endif

                    <form method="GET" action="{{ $baseUrl }}" class="space-y-5" aria-label="Filter products">
                        @if ($q)<input type="hidden" name="q" value="{{ $q }}">@endif
                        @if ($brand)<input type="hidden" name="brand" value="{{ $brand }}">@endif
                        @if ($unit)<input type="hidden" name="unit" value="{{ $unit }}">@endif
                        <div class="hidden lg:block">
                            <label for="sort" class="field-label">Sort by</label>
                            <select id="sort" name="sort" class="field" data-autosubmit>
                                @foreach ($sorts as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['sort'] ?? 'relevance') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <fieldset class="space-y-2">
                            <legend class="field-label">Availability</legend>
                            <label class="flex items-center gap-2.5 text-sm font-medium">
                                <input type="checkbox" name="in_stock" value="1" class="size-4 accent-[#0500FE]" @checked($filters['in_stock'] ?? false) data-autosubmit>
                                In stock only
                            </label>
                            <label class="flex items-center gap-2.5 text-sm font-medium">
                                <input type="checkbox" name="on_sale" value="1" class="size-4 accent-[#0500FE]" @checked($filters['on_sale'] ?? false) data-autosubmit>
                                On offer @if ($facets['on_sale'])<span class="lc-facet__n">{{ $facets['on_sale'] }}</span>@endif
                            </label>
                        </fieldset>
                        <fieldset>
                            <legend class="field-label">Price (TSh)</legend>
                            <div class="flex items-center gap-2">
                                <input type="number" name="min_price" min="0" step="100" value="{{ $filters['min_price'] ?? '' }}" placeholder="{{ $priceStats['min'] !== null ? number_format($priceStats['min'], 0, '.', '') : 'Min' }}" class="field" aria-label="Minimum price">
                                <span class="text-muted" aria-hidden="true">–</span>
                                <input type="number" name="max_price" min="0" step="100" value="{{ $filters['max_price'] ?? '' }}" placeholder="{{ $priceStats['max'] !== null ? number_format($priceStats['max'], 0, '.', '') : 'Max' }}" class="field" aria-label="Maximum price">
                            </div>
                            @error('min_price')<p class="field-error">{{ $message }}</p>@enderror
                            @error('max_price')<p class="field-error">{{ $message }}</p>@enderror
                        </fieldset>
                        <div class="flex gap-2">
                            <button class="btn btn-primary btn-sm flex-1">Apply</button>
                            <a href="{{ $baseUrl }}{{ $q ? '?q='.urlencode($q) : '' }}" class="btn btn-outline btn-sm">Clear</a>
                        </div>
                    </form>

                    @if (count($facets['brand']) > 0)
                        <nav aria-label="Filter by brand">
                            <h2 class="text-base tracking-tight">Brand</h2>
                            <ul class="lc-facet-list mt-2 text-sm">
                                @if ($brand)<li><a href="{{ $with(['brand' => null]) }}" class="lc-facet">All brands</a></li>@endif
                                @foreach ($facets['brand'] as $name => $n)
                                    <li><a href="{{ $with(['brand' => $brand === $name ? null : $name]) }}" @class(['lc-facet', 'is-active' => $brand === $name]) @if ($brand === $name) aria-current="true" @endif>
                                        <span class="truncate">{{ $name }}</span><span class="lc-facet__n">{{ $n }}</span>
                                    </a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endif

                    @if (count($facets['unit']) > 1 || $unit)
                        <nav aria-label="Filter by size or unit">
                            <h2 class="text-base tracking-tight">Size / unit</h2>
                            <ul class="lc-facet-list mt-2 text-sm">
                                @if ($unit)<li><a href="{{ $with(['unit' => null]) }}" class="lc-facet">All sizes</a></li>@endif
                                @foreach ($facets['unit'] as $code => $n)
                                    <li><a href="{{ $with(['unit' => $unit === $code ? null : $code]) }}" @class(['lc-facet', 'is-active' => $unit === $code]) @if ($unit === $code) aria-current="true" @endif>
                                        <span class="truncate">{{ $units[$code] ?? $code }}</span><span class="lc-facet__n">{{ $n }}</span>
                                    </a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endif
                </div>
            </details>
        </aside>

        {{-- Results --}}
        <div>
            @if ($products->isEmpty())
                <div class="card flex flex-col items-center px-6 py-14 text-center">
                    <span class="flex size-16 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="search" class="size-8" /></span>
                    <h2 class="mt-5 text-2xl">No exact matches</h2>
                    <p class="mt-2 max-w-md text-muted">
                        @if ($q)We couldn’t find a product named “{{ $q }}”. Try a shorter word, check the spelling, or search in English or Swahili (e.g. <em>rice</em> or <em>mchele</em>).
                        @else No products match these filters right now. @endif
                    </p>
                    <a href="{{ route('shop.catalogue') }}" class="btn btn-outline mt-6">Browse all products</a>
                </div>
                @if ($suggestions->isNotEmpty())
                    <h2 class="mt-10 text-xl">{{ $aiSuggestions ? 'Closest matches for “'.$q.'”' : 'You might like' }}</h2>
                    @if ($aiSuggestions)<p class="mt-1 text-sm text-muted">Suggested by meaning, not exact words.</p>@endif
                    <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 xl:grid-cols-4">
                        @foreach ($suggestions as $product)<x-product-card :product="$product" :search-term="$q" />@endforeach
                    </div>
                @endif
            @else
                <div class="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 xl:grid-cols-4">
                    @foreach ($products as $product)<x-product-card :product="$product" :search-term="$q" :highlight="$q ? ($highlights[$product->id] ?? null) : null" />@endforeach
                </div>
                <div class="mt-8">{{ $products->onEachSide(1)->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
