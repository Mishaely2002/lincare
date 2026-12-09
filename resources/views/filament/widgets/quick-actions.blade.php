<x-filament-widgets::widget class="lc-quick-actions">
    <x-filament::section>
        <x-slot name="heading">
            <span class="lc-section-title"><x-filament::icon icon="heroicon-s-bolt" class="lc-bolt" /> Quick Actions</span>
        </x-slot>
        <div class="lc-qa-grid">
            @forelse ($actions as $a)
                <a href="{{ $a['url'] }}" class="lc-qa-btn lc-qa-{{ $a['tone'] }}">
                    <x-filament::icon :icon="$a['icon']" class="lc-qa-icon" />
                    <span>{{ $a['label'] }}</span>
                </a>
            @empty
                <p class="lc-muted">No shortcuts for your role.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-widgets::widget>