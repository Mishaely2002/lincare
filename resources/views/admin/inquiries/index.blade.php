@extends('layouts.shop')

@section('title', 'Product inquiries')

@section('content')
<div class="container-site py-8">
    <div class="flex items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-3xl sm:text-4xl">Product inquiries</h1>
            <p class="text-muted">Customer questions about products.</p>
        </div>
        <a href="{{ route('shop.catalogue') }}" class="btn btn-outline">&larr; Back to shop</a>
    </div>

    <div class="flex gap-2 mb-6">
        <form method="GET" class="flex items-center gap-2">
            <select name="status" class="field" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" @selected($currentStatus === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if ($inquiries->isEmpty())
        <div class="card flex flex-col items-center px-6 py-16 text-center">
            <span class="flex size-16 items-center justify-center rounded-full bg-brand-50 text-brand"><x-lc-icon name="chat" class="size-8" /></span>
            <p class="mt-4 font-semibold text-deep">No inquiries</p>
            <p class="mt-1 text-sm text-muted">Customer questions will appear here.</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-line">
                <thead>
                    <tr class="bg-light">
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Product</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Customer</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Phone</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-muted">Date</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-muted">Message</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-white">
                    @foreach ($inquiries as $inquiry)
                        <tr class="group hover:bg-brand-50/50 transition-colors">
                            <td class="px-4 py-4">
                                <p class="font-semibold text-deep">{{ $inquiry->product?->name ?? 'Product removed' }}</p>
                                @if ($inquiry->product)
                                    <a href="{{ route('shop.product', $inquiry->product->slug) }}" class="text-xs text-brand hover:underline">View product</a>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-sm text-deep">{{ $inquiry->name }}</td>
                            <td class="px-4 py-4 text-sm text-deep">{{ $inquiry->phone }}</td>
                            <td class="px-4 py-4">
                                <span class="badge badge-{{ $inquiry->getBadgeColor() }}">{{ ucfirst($inquiry->status) }}</span>
                            </td>
                            <td class="px-4 py-4 text-sm text-deep">{{ $inquiry->created_at->format('d M Y, h:i A') }}</td>
                            <td class="px-4 py-4 text-right">
                                <button class="text-brand font-semibold text-sm hover:underline" onclick="showMessage('{{ $inquiry->id }}')">View</button>
                            </td>
                        </tr>
                        <tr id="msg-{{ $inquiry->id }}" hidden>
                            <td colspan="6" class="px-4 py-4">
                                <div class="card p-4">
                                    <p class="text-sm text-muted mb-2"><strong>Message:</strong></p>
                                    <p class="text-sm text-deep whitespace-pre-line">{{ $inquiry->message }}</p>
                                    @if ($inquiry->staff_response)
                                        <p class="text-sm text-muted mb-2 mt-3"><strong>Response:</strong></p>
                                        <p class="text-sm text-green-700 whitespace-pre-line">{{ $inquiry->staff_response }}</p>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $inquiries->links() }}
    @endif
</div>

<script>
    function showMessage(id) {
        const row = document.getElementById('msg-' + id);
        if (row) row.hidden = !row.hidden;
    }
</script>
@endsection
