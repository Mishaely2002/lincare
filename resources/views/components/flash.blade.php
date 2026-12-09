@if (session('status'))
    <div class="alert-ok alert" role="status"><x-lc-icon name="check-circle" class="size-5 shrink-0" /><p>{{ session('status') }}</p></div>
@endif
@if (session('warning'))
    <div class="alert-warn alert" role="status"><x-lc-icon name="alert" class="size-5 shrink-0" /><p>{{ session('warning') }}</p></div>
@endif
@if (session('error'))
    <div class="alert-error alert" role="alert"><x-lc-icon name="alert" class="size-5 shrink-0" /><p>{{ session('error') }}</p></div>
@endif
@if (session('issues'))
    <div class="alert-warn alert" role="status">
        <x-lc-icon name="info" class="size-5 shrink-0" />
        <div><p class="font-semibold">We updated your cart to match current prices and stock:</p>
            <ul class="mt-1 list-disc pl-5">@foreach (session('issues') as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>
    </div>
@endif
