/* LinCare storefront behaviour. Plain JS, no build step. Every feature degrades to normal forms/links without JS. */
(() => {
    'use strict';

    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

    // A product or category photo whose file is missing on the server shows the
    // standard placeholder instead of a broken-image icon. (Capture phase: image
    // load errors do not bubble.)
    const PHOTO_PLACEHOLDER = new URL('../images/product-placeholder.svg', document.currentScript?.src || location.href).href;
    const usePlaceholder = (img) => {
        if (!(img instanceof HTMLImageElement) || img.dataset.photoFallback) return;
        if (!/\/storage\//.test(img.currentSrc || img.src)) return;
        img.dataset.photoFallback = '1';
        img.removeAttribute('srcset');
        img.src = PHOTO_PLACEHOLDER;
    };
    document.addEventListener('error', (e) => usePlaceholder(e.target), true);
    // Photos that already failed before this deferred script ran.
    $$('img').forEach((img) => { if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) usePlaceholder(img); });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Toggle panels (mobile menu).
    $$('[data-toggle]').forEach((btn) => {
        const target = document.querySelector(btn.dataset.toggle);
        if (!target) return;
        btn.addEventListener('click', () => {
            const open = target.hidden;
            target.hidden = !open;
            btn.setAttribute('aria-expanded', String(open));
        });
    });

    // Confirm destructive submits.
    $$('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!window.confirm(form.dataset.confirm)) e.preventDefault();
        });
    });

    // Auto-submit filter controls (delegated, so it also works on results loaded without a page reload).
    document.addEventListener('change', (e) => {
        if (e.target.matches?.('[data-autosubmit]')) e.target.form?.requestSubmit();
    });

    // Quantity steppers, clamped to min/max.
    $$('[data-stepper]').forEach((wrap) => {
        const input = wrap.querySelector('input[type=number]');
        const autosubmit = wrap.hasAttribute('data-autosubmit-stepper');
        let timer;
        const clamp = (v) => {
            const min = Number(input.min || 0), max = Number(input.max || 9999);
            return Math.max(min, Math.min(max, Number.isFinite(v) ? Math.trunc(v) : min));
        };
        const queueSubmit = () => {
            if (!autosubmit) return;
            clearTimeout(timer);
            timer = setTimeout(() => input.form?.requestSubmit(), 600);
        };
        $$('[data-step]', wrap).forEach((btn) => btn.addEventListener('click', () => {
            const next = clamp(Number(input.value) + Number(btn.dataset.step));
            if (next !== Number(input.value)) { input.value = next; queueSubmit(); }
        }));
        input.addEventListener('change', () => { input.value = clamp(Number(input.value)); queueSubmit(); });
    });

    // Product gallery thumbnails.
    $$('[data-gallery]').forEach((gallery) => {
        const main = gallery.querySelector('[data-gallery-main]');
        $$('[data-gallery-thumb]', gallery).forEach((thumb) => thumb.addEventListener('click', () => {
            if (!main) return;
            main.src = thumb.dataset.galleryThumb;
            main.alt = thumb.dataset.alt || '';
            $$('[data-gallery-thumb]', gallery).forEach((t) => t.removeAttribute('aria-current'));
            thumb.setAttribute('aria-current', 'true');
        }));
    });

    // Search autocomplete.
    $$('form[data-autocomplete]').forEach((form) => {
        const input = form.querySelector('input[name=q]');
        const list = form.querySelector('[role=listbox]');
        const url = form.dataset.autocomplete;
        let timer, controller, active = -1, items = [];

        const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; };
        const highlight = (i) => {
            const opts = $$('[role=option]', list);
            opts.forEach((o, idx) => o.classList.toggle('bg-brand-50', idx === i));
            active = i;
            if (opts[i]) input.setAttribute('aria-activedescendant', opts[i].id);
        };
        // Empty box: show popular searches (fetched once per page).
        let popular = null;
        const renderPopular = async () => {
            if (popular === null) {
                try {
                    const res = await fetch(`${url}?q=`, { headers: { Accept: 'application/json' } });
                    popular = res.ok ? ((await res.json()).popular || []) : [];
                } catch (e) { popular = []; }
            }
            if (!popular.length || input.value.trim().length >= 2) return;
            items = popular.map((t) => ({ url: `${form.action}?q=${encodeURIComponent(t)}` }));
            list.innerHTML = `<li class="px-2.5 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wider text-muted" role="presentation">Popular searches</li>`
                + `<li role="presentation"><div class="lc-pop">${popular.map((t, i) => `<a id="sugg-${i}" role="option" aria-selected="false" href="${esc(items[i].url)}">${esc(t)}</a>`).join('')}</div></li>`;
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            active = -1;
        };
        input.addEventListener('focus', () => { if (input.value.trim().length < 2) renderPopular(); });

        // name_html is escaped on the server; only <mark> highlight tags are added there.
        const render = (data, q) => {
            const results = data.results || [];
            const cats = data.categories || [];
            const allUrl = `${form.action}?q=${encodeURIComponent(q)}`;
            items = [
                ...cats.map((c) => ({ url: c.url })),
                ...results.map((r) => ({ url: r.url })),
                { url: allUrl },
            ];
            let i = 0;
            const opt = (inner, url) => `<li id="sugg-${i++}" role="option" aria-selected="false"><a href="${esc(url)}" class="flex items-center gap-3 rounded-lg px-2.5 py-2 hover:bg-brand-50">${inner}</a></li>`;

            let html = '';
            if (cats.length) {
                html += `<li class="px-2.5 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wider text-muted" role="presentation">Categories</li>`;
                html += cats.map((c) => opt(`<span class="flex size-8 items-center justify-center rounded-lg bg-brand-50 text-brand">#</span><span class="text-sm font-semibold text-deep">${esc(c.name)}${c.name_sw ? ` <span class="font-normal text-muted">· ${esc(c.name_sw)}</span>` : ''}</span>`, c.url)).join('');
            }
            if (results.length) {
                html += `<li class="px-2.5 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wider text-muted" role="presentation">Products</li>`;
                html += results.map((r) => opt(`
                    <span class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-light">${r.image ? `<img src="${esc(r.image)}" alt="" class="size-full object-contain">` : ''}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-deep">${r.name_html || esc(r.name)}</span><span class="block text-xs text-muted">${r.brand ? esc(r.brand) + ' · ' : ''}${esc(r.unit)}${r.in_stock ? '' : ' · <span class="text-red">Out of stock</span>'}</span></span>
                    <span class="shrink-0 text-right"><span class="block text-sm font-bold text-deep">${esc(r.price)}${r.discount ? `<span class="lc-sugg-off">-${Number(r.discount)}%</span>` : ''}</span>${r.compare_price ? `<span class="block text-xs text-muted line-through">${esc(r.compare_price)}</span>` : ''}</span>`, r.url)).join('');
            } else if (!cats.length) {
                html += `<li class="px-3 py-3 text-sm text-muted" role="presentation">No quick matches for “${esc(q)}”. Try another spelling, or English/Swahili (rice / mchele).</li>`;
            }
            html += opt(`<span class="w-full text-center text-sm font-semibold text-brand">See all ${data.total ? data.total + ' ' : ''}results for “${esc(q)}” →</span>`, allUrl);

            list.innerHTML = html;
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            active = -1;
        };

        input.addEventListener('input', () => {
            const q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 2) { close(); if (!q.length) renderPopular(); return; }
            timer = setTimeout(async () => {
                controller?.abort();
                controller = new AbortController();
                try {
                    const res = await fetch(`${url}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
                    if (!res.ok) return close();
                    const data = await res.json();
                    if (input.value.trim() === q) render(data, q);
                } catch (e) { if (e.name !== 'AbortError') close(); }
            }, 120);
        });

        input.addEventListener('keydown', (e) => {
            if (list.hidden || !items.length) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); highlight((active + 1) % items.length); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); highlight((active - 1 + items.length) % items.length); }
            else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); window.location.href = items[active].url; }
            else if (e.key === 'Escape') { close(); }
        });
        document.addEventListener('click', (e) => { if (!form.contains(e.target)) close(); });
    });

    // Catalogue filters: folded on phones unless a filter is active.
    const foldFilters = (root = document) => {
        if (!window.matchMedia('(max-width: 1023px)').matches) return;
        $$('details[data-fold-mobile="1"]', root).forEach((d) => d.removeAttribute('open'));
    };
    foldFilters();

    // Catalogue: filters, facets, sorting and paging update the results without a full page reload.
    // Plain links/forms keep working without JS; any failure falls back to normal navigation.
    const liveSelector = '[data-live-results]';
    const isListingUrl = (u) => u.origin === location.origin && /\/supermarket\/(products|category\/)/.test(u.pathname);
    let liveController;
    const loadResults = async (href, push = true) => {
        const box = document.querySelector(liveSelector);
        if (!box) { location.href = href; return; }
        liveController?.abort();
        liveController = new AbortController();
        box.classList.add('is-loading');
        try {
            const res = await fetch(href, { headers: { 'X-Requested-With': 'fetch' }, signal: liveController.signal });
            if (!res.ok) throw new Error(String(res.status));
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const next = doc.querySelector(liveSelector);
            if (!next) throw new Error('no results');
            box.replaceWith(next);
            document.title = doc.title;
            if (push) history.pushState({ live: true }, '', href);
            foldFilters(next);
            const top = next.getBoundingClientRect().top;
            if (top < 0) window.scrollBy({ top: top - 140, behavior: 'smooth' });
        } catch (e) {
            if (e.name !== 'AbortError') location.href = href;
        }
    };
    if (document.querySelector(liveSelector)) {
        document.addEventListener('click', (e) => {
            const a = e.target.closest?.(`${liveSelector} a[href]`);
            if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || a.target) return;
            const u = new URL(a.href, location.href);
            if (!isListingUrl(u)) return;
            e.preventDefault();
            loadResults(u.href);
        });
        document.addEventListener('submit', (e) => {
            const f = e.target;
            if (!f.closest?.(liveSelector) || (f.method || 'get').toLowerCase() !== 'get') return;
            const u = new URL(f.action, location.href);
            if (!isListingUrl(u)) return;
            e.preventDefault();
            const params = new URLSearchParams();
            new FormData(f).forEach((v, k) => { if (String(v) !== '') params.append(k, v); });
            u.search = params.toString();
            loadResults(u.href);
        });
        window.addEventListener('popstate', () => loadResults(location.href, false));
    }
})();

// Missing product photos: swap the browser's broken-image icon and alt text for a basket placeholder.
(function () {
    const placeholder = 'data:image/svg+xml,' + encodeURIComponent(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#0500FE" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' +
        '<path d="m5 11 4-7M19 11l-4-7M2 11h20M3.5 11l1.6 7.4A2 2 0 0 0 7 20h10a2 2 0 0 0 1.9-1.6L20.5 11M9 15v2M15 15v2M12 15v2"/></svg>');
    const fix = (img) => {
        if (!img || img.tagName !== 'IMG' || img.dataset.lcBroken) return;
        img.dataset.lcBroken = '1';
        img.removeAttribute('srcset');
        img.closest('picture')?.querySelectorAll('source').forEach((s) => s.remove());
        img.src = placeholder;
        img.classList.add('lc-img-broken');
    };
    document.addEventListener('error', (e) => fix(e.target), true);
    // Images that failed before this script ran.
    document.querySelectorAll('img').forEach((img) => { if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) fix(img); });
})();
