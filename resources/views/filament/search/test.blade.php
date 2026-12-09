@include('filament.search._styles')
<x-filament::section heading="Try a search" description="Runs exactly what customers get (Most relevant), including typo tolerance, synonyms, stop words, ranking and AI.">
    <input type="search" wire:model.live.debounce.350ms="testQuery" class="lc-se-input" placeholder="e.g. mchele, mlik, cooking oil, something to wash clothes" autocomplete="off" aria-label="Test search">

    @if ($q !== '')
        <p class="lc-se-muted" style="margin:.8rem 0">
            {{ $total }} result(s) in {{ $ms }} ms ·
            engine: <strong>{{ $engine === 'meilisearch' ? 'Meilisearch' : 'MySQL fallback' }}</strong>{{ $semantic ? ' + AI' : '' }}
        </p>
        @if (count($results))
            <table class="lc-se-table">
                <thead><tr><th>#</th><th>Product</th><th>SKU</th><th>Brand</th><th>Category</th><th class="num">Price</th><th>Stock</th></tr></thead>
                <tbody>
                @foreach ($results as $i => $r)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{!! $r['name'] !!}</td>{{-- escaped by ProductSearch; only <mark> added --}}
                        <td>{{ $r['sku'] }}</td><td>{{ $r['brand'] }}</td><td>{{ $r['category'] }}</td>
                        <td class="num">{{ $r['price'] }}</td>
                        <td>{!! $r['in_stock'] ? '<span class="lc-se-ok">In stock</span>' : '<span class="lc-se-bad">Out</span>' !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @elseif (count($ai))
            <p style="font-weight:600;margin-bottom:.4rem">No keyword matches — customers will see these AI “closest matches”:</p>
            <table class="lc-se-table">
                <tbody>@foreach ($ai as $r)<tr><td>{!! $r['name'] !!}</td><td>{{ $r['sku'] }}</td><td class="num">{{ $r['price'] }}</td></tr>@endforeach</tbody>
            </table>
        @else
            <p class="lc-se-bad">No results. Consider adding a synonym or the product.</p>
        @endif
    @endif
</x-filament::section>
