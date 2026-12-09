@include('filament.search._styles')
@php $s = $summary; @endphp
<div class="space-y-6">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
        <p class="lc-se-muted">Anonymous counts only — no customer names, accounts or IP addresses are stored.</p>
        <div class="lc-se-period" role="group" aria-label="Period">
            @foreach ([7, 30, 90] as $d)
                <button type="button" wire:click="setAnalyticsDays({{ $d }})" @class(['is-on' => $days === $d])>{{ $d }} days</button>
            @endforeach
        </div>
    </div>

    <div class="lc-se-grid">
        <div class="lc-se-stat"><div class="lc-se-stat__label">Searches</div><div class="lc-se-stat__value">{{ number_format($s['searches']) }}</div><div class="lc-se-stat__hint">{{ number_format($s['terms']) }} different terms</div></div>
        <div class="lc-se-stat"><div class="lc-se-stat__label">No results</div><div class="lc-se-stat__value {{ $s['zero_rate'] > 15 ? 'lc-se-bad' : '' }}">{{ $s['zero_rate'] }}%</div><div class="lc-se-stat__hint">{{ number_format($s['zero']) }} searches found nothing</div></div>
        <div class="lc-se-stat"><div class="lc-se-stat__label">Search → product click</div><div class="lc-se-stat__value">{{ $s['ctr'] }}%</div><div class="lc-se-stat__hint">{{ number_format($s['clicks']) }} product views from search</div></div>
        <div class="lc-se-stat"><div class="lc-se-stat__label">Search → add to cart</div><div class="lc-se-stat__value lc-se-ok">{{ $s['cart_rate'] }}%</div><div class="lc-se-stat__hint">{{ number_format($s['cart_adds']) }} add-to-carts from search</div></div>
    </div>

    <div class="lc-se-cols">
        <x-filament::section heading="Top searches">
            @if ($topTerms->isNotEmpty())
                <table class="lc-se-table">
                    <thead><tr><th>Term</th><th class="num">Searches</th><th class="num">Click rate</th><th class="num">To cart</th></tr></thead>
                    <tbody>
                    @foreach ($topTerms as $t)
                        <tr><td><strong>{{ $t->term }}</strong></td><td class="num">{{ $t->searches }}</td><td class="num">{{ $t->click_rate }}%</td><td class="num">{{ $t->cart_adds }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @else <p class="lc-se-muted">No searches in this period yet.</p> @endif
        </x-filament::section>

        <x-filament::section heading="Searches with no results" description="Add the product, or teach search a synonym (Search insights → Add synonym).">
            @if ($zeroTerms->isNotEmpty())
                <table class="lc-se-table">
                    <thead><tr><th>Term</th><th class="num">Times</th><th>Last</th></tr></thead>
                    <tbody>
                    @foreach ($zeroTerms as $t)
                        <tr><td><strong class="lc-se-bad">{{ $t->term }}</strong></td><td class="num">{{ $t->zero_result_searches }}</td><td>{{ $t->last_searched_at?->diffForHumans() }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <p style="margin-top:.75rem"><a href="{{ \App\Filament\Resources\SearchTerms\SearchTermResource::getUrl('index') }}" style="color:#0500FE;font-weight:600">Open Search insights →</a></p>
            @else <p class="lc-se-muted">Every search found something. 🎉</p> @endif
        </x-filament::section>

        <x-filament::section heading="Products found most through search">
            @if (count($topProducts))
                <table class="lc-se-table">
                    <thead><tr><th>Product</th><th class="num">Clicks</th><th class="num">To cart</th></tr></thead>
                    <tbody>
                    @foreach ($topProducts as $p)
                        <tr><td>{{ $p['name'] }}</td><td class="num">{{ $p['clicks'] }}</td><td class="num">{{ $p['cart_adds'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @else <p class="lc-se-muted">No product clicks from search yet.</p> @endif
        </x-filament::section>

        <x-filament::section heading="Trending this week" description="Searched more in the last 7 days than the 7 days before.">
            @if (count($trending))
                <table class="lc-se-table">
                    <thead><tr><th>Term</th><th class="num">Last 7 days</th><th class="num">Week before</th></tr></thead>
                    <tbody>
                    @foreach ($trending as $t)
                        <tr><td><strong>{{ $t['term'] }}</strong></td><td class="num lc-se-ok">{{ $t['recent'] }}</td><td class="num">{{ $t['previous'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @else <p class="lc-se-muted">Nothing trending yet.</p> @endif
        </x-filament::section>
    </div>
</div>
