{{-- The client-supplied LinCare logo, shown as-is (never recoloured or stretched). --}}
@props(['class' => 'h-12 w-auto'])
<img src="{{ asset(config('brand.logo')) }}" alt="LinCare Supermarket" {{ $attributes->merge(['class' => $class.' object-contain']) }} width="225" height="225">
