@include('filament.search._styles')
@php
    $synced = $h['online'] && $h['indexed'] === $h['expected'];
    $last = is_array($h['last_rebuild']) ? $h['last_rebuild'] : null;
    $emb = $h['embedder'];
@endphp
<div class="space-y-6">
    @if ($h['error'])
        <x-filament::section>
            <p class="lc-se-bad" style="font-weight:600">{{ $h['error'] }}</p>
            <p class="lc-se-muted" style="margin-top:.35rem">Customers still get results from the MySQL fallback search (no typo tolerance or AI).</p>
        </x-filament::section>
    @endif

    <div class="lc-se-grid">
        <div class="lc-se-stat">
            <div class="lc-se-stat__label">Engine</div>
            <div class="lc-se-stat__value {{ $h['online'] ? 'lc-se-ok' : 'lc-se-bad' }}">{{ $h['online'] ? 'Online' : 'Offline' }}</div>
            <div class="lc-se-stat__hint">{{ $h['version'] ? 'Meilisearch '.$h['version'] : $h['host'] }}</div>
        </div>
        <div class="lc-se-stat">
            <div class="lc-se-stat__label">Indexed products</div>
            <div class="lc-se-stat__value {{ $synced ? '' : 'lc-se-warn' }}">{{ $h['indexed'] ?? '—' }} <span style="font-size:1rem;color:#64748b">/ {{ $h['expected'] }}</span></div>
            <div class="lc-se-stat__hint">{{ $synced ? 'In sync with the shop' : 'Should equal visible products — rebuild if it stays different' }}</div>
        </div>
        <div class="lc-se-stat">
            <div class="lc-se-stat__label">Indexing now</div>
            <div class="lc-se-stat__value">{{ $h['indexing'] ? 'Yes' : 'No' }}</div>
            <div class="lc-se-stat__hint">{{ $h['pending'] }} task(s) waiting in Meilisearch</div>
        </div>
        <div class="lc-se-stat">
            <div class="lc-se-stat__label">AI search</div>
            <div class="lc-se-stat__value">{{ $emb ? 'On' : 'Off' }}</div>
            <div class="lc-se-stat__hint">{{ $emb ? ($emb['model'] ?? $emb['source'] ?? 'embedder').' · '.(\App\Services\SearchSettings::hybridEverywhere() ? 'hybrid' : 'rescue mode') : 'Keyword search with typo tolerance' }}</div>
        </div>
        <div class="lc-se-stat">
            <div class="lc-se-stat__label">Last full rebuild</div>
            <div class="lc-se-stat__value" style="font-size:1.1rem">{{ $last ? \Illuminate\Support\Carbon::parse($last['at'])->diffForHumans() : 'Never' }}</div>
            <div class="lc-se-stat__hint {{ $last && ! $last['ok'] ? 'lc-se-bad' : '' }}">
                @if ($last){{ $last['ok'] ? $last['indexed'].' products in '.$last['seconds'].'s' : 'Failed: '.$last['error'] }}@else Runs nightly at 03:15 @endif
            </div>
        </div>
    </div>

    <x-filament::section heading="How the index stays in sync" collapsible collapsed>
        <ul class="lc-se-muted" style="list-style:disc;padding-left:1.2rem;line-height:1.7">
            <li>Saving a product (price, name, status, category, images), stock movements, orders and category changes update the index automatically through the background queue, with retries.</li>
            <li>Every hour, products with new sales, clicks or add-to-carts get their “popular / best selling” ranking refreshed.</li>
            <li>Every night at 03:15 the whole index is rebuilt from MySQL and swapped in without downtime. “Rebuild index” above does the same on demand.</li>
            <li>Search results are always re-loaded from MySQL, so customers never see a stale price, stock level or a hidden product.</li>
        </ul>
    </x-filament::section>

    @if (count($h['failed']))
        <x-filament::section heading="Indexing errors" description="Most recent failed Meilisearch tasks for this index.">
            <table class="lc-se-table">
                <thead><tr><th>Task</th><th>Type</th><th>When</th><th>Error</th></tr></thead>
                <tbody>
                @foreach ($h['failed'] as $t)
                    <tr>
                        <td>#{{ $t['uid'] }}</td>
                        <td>{{ $t['type'] }}</td>
                        <td style="white-space:nowrap">{{ $t['enqueued'] ? \Illuminate\Support\Carbon::parse($t['enqueued'])->diffForHumans() : '' }}</td>
                        <td class="lc-se-err">{{ $t['error'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif

    <x-filament::section heading="Recent index activity">
        @if (count($h['tasks']))
            <table class="lc-se-table">
                <thead><tr><th>Task</th><th>Type</th><th>Status</th><th class="num">Documents</th><th>When</th></tr></thead>
                <tbody>
                @foreach ($h['tasks'] as $t)
                    <tr>
                        <td>#{{ $t['uid'] }}</td>
                        <td>{{ $t['type'] }}</td>
                        <td><x-filament::badge :color="match ($t['status']) { 'succeeded' => 'success', 'failed' => 'danger', 'canceled' => 'gray', default => 'warning' }">{{ $t['status'] }}</x-filament::badge></td>
                        <td class="num">{{ $t['documents'] ?? '' }}</td>
                        <td style="white-space:nowrap">{{ $t['enqueued'] ? \Illuminate\Support\Carbon::parse($t['enqueued'])->diffForHumans() : '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <p class="lc-se-muted">No index activity yet.</p>
        @endif
    </x-filament::section>

    @if ($h['fields'])
        <x-filament::section heading="Indexed fields" collapsible collapsed>
            <div class="lc-se-chips">
                @foreach ($h['fields'] as $field => $count)<span class="lc-se-chip">{{ $field }} · {{ $count }}</span>@endforeach
            </div>
        </x-filament::section>
    @endif
</div>
