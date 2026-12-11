@extends('layouts.shop')

@section('title', 'Notifications')

@section('content')
<div class="container-site max-w-3xl py-8">
    <div class="lc-ntf-head">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-red">LinCare</p>
            <h1 class="text-3xl">Notifications</h1>
            <p class="text-sm text-muted">{{ $unread ? $unread.' unread' : 'You are all caught up.' }}</p>
        </div>
        @if ($unread)
            <form method="POST" action="{{ route('notifications.read-all') }}">@csrf
                <button class="btn btn-outline btn-sm">Mark all as read</button>
            </form>
        @endif
    </div>

    <div class="lc-ntf-banner" aria-hidden="true"><x-lc-icon name="bell" /></div>

    @if ($notifications->isEmpty())
        <div class="card mt-6 px-6 py-14 text-center">
            <x-lc-icon name="bell" class="mx-auto size-10 text-brand/40" />
            <p class="mt-3 font-semibold text-deep">No notifications yet</p>
        </div>
    @else
        <ul class="lc-ntf-list">
            @foreach ($notifications as $n)
                @php
                    $lc = $n->data['lc'] ?? [];
                    $contact = ! empty($lc['live_contact']) ? ($live[$lc['order_id'] ?? 0] ?? null) : null;
                    $tel = $contact['tel'] ?? ($lc['phone_tel'] ?? null);
                    $phone = $contact['phone'] ?? ($lc['phone_display'] ?? null);
                @endphp
                <li @class(['lc-ntf', 'is-unread' => ! $n->read_at])>
                    <span class="lc-ntf__dot" aria-hidden="true"></span>
                    <div class="lc-ntf__body">
                        <p class="lc-ntf__title">{{ $n->data['title'] ?? 'Notification' }}</p>
                        @if (! empty($n->data['body']))
                            <div class="lc-ntf__text">{!! str($n->data['body'])->sanitizeHtml() !!}</div>
                        @endif
                        @if ($contact)
                            <p class="lc-ntf__text">Customer: <strong>{{ $contact['name'] }}</strong></p>
                        @elseif (! empty($lc['live_contact']) && ($lc['type'] ?? '') === 'rider.assigned')
                            <p class="lc-ntf__text">This delivery is no longer active on your list.</p>
                        @endif
                        <p class="lc-ntf__meta">{{ $n->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y, H:i') }}{{ $n->read_at ? '' : ' · Unread' }}</p>
                        <div class="lc-ntf__actions">
                            @if (! empty($lc['url']))
                                <form method="POST" action="{{ route('notifications.open', $n->id) }}">@csrf
                                    <button class="btn btn-primary btn-sm">Open</button>
                                </form>
                            @endif
                            @if ($tel)
                                <a href="{{ $tel }}" class="lc-call lc-call--sm"><x-lc-icon name="phone" /> Call {{ $phone }}</a>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-6">{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
