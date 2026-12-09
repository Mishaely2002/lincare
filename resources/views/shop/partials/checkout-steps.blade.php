@php $steps = [1 => 'Delivery', 2 => 'Review', 3 => 'Pay with ClickPesa']; @endphp
<ol class="mb-8 flex flex-wrap items-center gap-2 text-sm" aria-label="Checkout progress">
    @foreach ($steps as $n => $label)
        <li class="flex items-center gap-2">
            <span @class([
                'flex size-7 items-center justify-center rounded-full text-xs font-bold',
                'bg-brand text-white' => $n === $step,
                'bg-brand-50 text-brand' => $n < $step,
                'bg-light text-muted' => $n > $step,
            ]) @if ($n === $step) aria-current="step" @endif>{{ $n < $step ? '✓' : $n }}</span>
            <span @class(['font-semibold text-deep' => $n === $step, 'text-muted' => $n !== $step])>{{ $label }}</span>
            @if (! $loop->last)<span class="mx-1 h-px w-6 bg-line" aria-hidden="true"></span>@endif
        </li>
    @endforeach
</ol>
