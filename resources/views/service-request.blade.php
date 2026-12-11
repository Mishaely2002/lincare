@extends('layouts.site')

@section('title', 'Make a request')

@section('content')
<section class="bg-gradient-to-b from-[#eef0ff] to-white pt-4 pb-10">
    <nav class="container-site mb-8 flex flex-wrap items-center gap-1.5 text-sm" aria-label="Breadcrumb">
        <a href="{{ route('home') }}" class="text-muted hover:text-brand" aria-label="Home"><x-lc-icon name="home" class="size-4" /></a>
        <x-lc-icon name="arrow-right" class="size-3 text-muted" />
        <span class="font-medium text-ink" aria-current="page">Make a request</span>
    </nav>
    <div class="container-site grid gap-12 lg:grid-cols-[1fr_1.2fr]">
        <div>
            <p class="eyebrow">Make a request</p>
            <h1 class="mt-5 text-4xl leading-[1.05] sm:text-5xl">Tell us what you need.</h1>
            <p class="mt-5 max-w-md text-[17px] leading-relaxed text-muted">Send your preferred date and contact details. Our team will follow up to confirm availability. Nothing is booked or charged until we confirm with you.</p>
            <div class="alert-info alert mt-8 max-w-md">
                <x-lc-icon name="basket" class="size-5 shrink-0 text-brand" />
                <p>Shopping for groceries? <a href="{{ route('shop.home') }}" class="font-semibold text-brand underline">Browse LinCare Supermarket</a> and add items straight to your cart.</p>
            </div>
        </div>

        <div class="card p-6 sm:p-8">
            @if (session('status'))
                <div class="py-6 text-center" role="status">
                    <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-green-50 text-ok"><x-lc-icon name="check-circle" class="size-8" /></span>
                    <h2 class="mt-4 text-2xl">Request received</h2>
                    <p class="mt-2 text-muted">{{ session('status') }}</p>
                    <a href="{{ route('home') }}" class="btn btn-outline mt-6">Back to home</a>
                </div>
            @else
                <form method="POST" action="{{ route('service-request.store') }}" class="grid gap-5 sm:grid-cols-2" novalidate>
                    @csrf
                    <fieldset class="sm:col-span-2">
                        <legend class="field-label">Service <span class="text-red" aria-hidden="true">*</span></legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach (\App\Models\ServiceRequest::SERVICES as $key => $label)
                                <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-line px-3.5 py-3 text-[15px] font-medium has-[:checked]:border-brand has-[:checked]:bg-brand-50">
                                    <input type="radio" name="service" value="{{ $key }}" class="accent-[#0500FE]" @checked(old('service', $service) === $key) required>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @error('service')<p class="field-error">{{ $message }}</p>@enderror
                    </fieldset>
                    <x-field name="name" label="Your name" required autocomplete="name" :value="auth()->user()?->name" />
                    <x-field name="phone" label="Phone number" type="tel" required autocomplete="tel" placeholder="07XX XXX XXX" :value="auth()->user()?->phone" />
                    <x-field name="email" label="Email (optional)" type="email" autocomplete="email" class="sm:col-span-2" :value="auth()->user()?->email" />
                    <x-field name="preferred_date" label="Preferred date" type="date" :min="now()->toDateString()" />
                    <div>
                        <label for="f_preferred_time" class="field-label">Preferred time</label>
                        <select id="f_preferred_time" name="preferred_time" class="field">
                            <option value="">Any time</option>
                            @foreach (['Morning', 'Afternoon', 'Evening'] as $t)<option @selected(old('preferred_time') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                    <x-field name="notes" label="Notes" type="textarea" class="sm:col-span-2" maxlength="1000" placeholder="Anything useful, e.g. car type, location, or your shopping list." />
                    {{-- Honeypot: real visitors never fill this. --}}
                    <div class="hidden" aria-hidden="true"><label>Leave empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <div class="sm:col-span-2">
                        <button class="btn btn-red w-full sm:w-auto">Send request <x-lc-icon name="arrow-up-right" class="size-4" /></button>
                        <p class="mt-3 text-sm text-muted">We use your details only to respond to this request.</p>
                    </div>
                </form>
            @endif
        </div>
    </div>
</section>
@endsection
