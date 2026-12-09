@include('filament.search._styles')
<x-filament::section heading="Filters and sorting (managed in code)" collapsible collapsed
    description="The shop’s filter sidebar and sort menu depend on these fields, so they are fixed. They are listed here for reference.">
    <p class="lc-se-muted" style="font-weight:600;margin-bottom:.4rem">Filterable</p>
    <div class="lc-se-chips">@foreach ($filterable as $f)<span class="lc-se-chip">{{ $f }}</span>@endforeach</div>
    <p class="lc-se-muted" style="font-weight:600;margin:.9rem 0 .4rem">Sortable</p>
    <div class="lc-se-chips">@foreach ($sortable as $f)<span class="lc-se-chip">{{ $f }}</span>@endforeach</div>
    <p class="lc-se-muted" style="margin-top:.9rem">Synonyms are managed under <a href="{{ \App\Filament\Resources\SearchSynonyms\SearchSynonymResource::getUrl('index') }}" style="color:#0500FE;font-weight:600">Search synonyms</a> and applied automatically.</p>
</x-filament::section>
