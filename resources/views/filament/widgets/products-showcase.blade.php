<x-filament-widgets::widget class="lc-products-showcase">
    <x-filament::section>
        <x-slot name="heading">
            <span class="lc-section-title"><x-filament::icon icon="heroicon-s-cube" class="lc-cube" /> Products Management</span>
        </x-slot>
        <x-slot name="afterHeader">
            <a href="{{ $allUrl }}" class="lc-link">View All →</a>
        </x-slot>
        @if ($products->isEmpty())
            <p class="lc-muted">No products yet. Add or import products to see them here.</p>
        @else
            <div class="lc-ps-strip">
                @foreach ($products as $p)
                    <a href="{{ $p['url'] }}" class="lc-ps-card">
                        <span class="lc-ps-img">
                            @if ($p['image'])<img src="{{ $p['image'] }}" alt="" loading="lazy">@else<x-filament::icon icon="heroicon-o-photo" class="lc-ps-ph" />@endif
                        </span>
                        <span class="lc-ps-name">{{ $p['name'] }}</span>
                        <span class="lc-ps-price">{{ $p['price'] }}</span>
                        <span class="lc-ps-stock lc-tone-{{ $p['status'][1] }}">{{ $p['status'][0] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>