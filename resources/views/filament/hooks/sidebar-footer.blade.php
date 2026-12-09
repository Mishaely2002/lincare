<div>
    <form method="POST" action="{{ route('filament.admin.auth.logout') }}">
        @csrf
        <button type="submit" class="lc-sidebar-logout">
            <x-filament::icon icon="heroicon-o-arrow-left-start-on-rectangle" /> <span class="lc-sidebar-brand-text">Logout</span>
        </button>
    </form>
    <div class="lc-sidebar-brand lc-sidebar-brand-text">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20.5" r="1.3"/><circle cx="17" cy="20.5" r="1.3"/></svg>
        <strong>Lin Care<br>Supermarket</strong>
        <em>Shopping Made Easy!</em>
        <span class="lc-swoosh"></span>
    </div>
</div>