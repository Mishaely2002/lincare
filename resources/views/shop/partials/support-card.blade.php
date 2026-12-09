@php use App\Support\Contact; $phone = Contact::phone(); $email = Contact::email(); $wa = Contact::whatsapp('Habari LinCare! I need help with my order.'); @endphp
@if ($phone || $email || $wa)
    <div class="card p-5">
        <h3 class="text-base font-semibold text-deep mb-2">Need help?</h3>
        <ul class="space-y-2 text-sm">
            @if ($phone)<li class="flex items-center gap-2"><x-lc-icon name="phone" class="size-4 text-brand" /><a href="{{ Contact::tel($phone) }}" class="font-semibold text-deep hover:text-brand">{{ Contact::display($phone) }}</a></li>@endif
            @if ($email)<li class="flex items-center gap-2"><x-lc-icon name="mail" class="size-4 text-brand" /><a href="mailto:{{ $email }}" class="font-semibold text-deep hover:text-brand break-all">{{ $email }}</a></li>@endif
            @if ($wa)<li class="flex items-center gap-2"><x-lc-icon name="phone" class="size-4 text-[#1FA855]" /><a href="{{ $wa }}" target="_blank" rel="noopener" class="font-semibold text-deep hover:text-brand">WhatsApp</a></li>@endif
        </ul>
    </div>
@endif
