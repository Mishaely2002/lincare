/*
 * Product image gallery with zoom. No dependencies.
 *  Desktop: hover magnifier lens using the ORIGINAL image, thumbnails, arrows.
 *  All devices: fullscreen viewer with zoom in/out buttons, wheel zoom, drag to pan,
 *  pinch-to-zoom, double-tap zoom, swipe between images, keyboard (← → + − Esc).
 */
(() => {
    'use strict';

    document.querySelectorAll('[data-zoom-gallery]').forEach((root) => {
        const images = JSON.parse(root.dataset.images || '[]');
        if (!images.length) return;
        const main = root.querySelector('[data-main]');
        const stage = root.querySelector('[data-stage]');
        const lens = root.querySelector('[data-lens]');
        const counter = root.querySelector('[data-counter]');
        const thumbs = root.querySelectorAll('[data-thumb]');
        const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        let index = 0;

        // Preload originals so zoom is sharp immediately.
        images.forEach((im) => { const i = new Image(); i.src = im.src; });

        const show = (i) => {
            index = (i + images.length) % images.length;
            main.src = images[index].src;
            main.alt = images[index].alt;
            thumbs.forEach((t) => t.setAttribute('aria-current', String(+t.dataset.thumb === index)));
            if (counter) counter.textContent = `${index + 1} / ${images.length}`;
        };
        thumbs.forEach((t) => t.addEventListener('click', () => show(+t.dataset.thumb)));
        root.querySelector('[data-prev]')?.addEventListener('click', () => show(index - 1));
        root.querySelector('[data-next]')?.addEventListener('click', () => show(index + 1));

        // Hover magnifier (desktop only). Uses the displayed image's real rendered box.
        if (canHover && lens) {
            const ZOOM = 2.6;
            const renderedBox = () => {
                const r = main.getBoundingClientRect();
                const ratio = Math.min((r.width - 48) / main.naturalWidth, (r.height - 48) / main.naturalHeight);
                const w = main.naturalWidth * ratio, h = main.naturalHeight * ratio;
                return { left: r.left + (r.width - w) / 2, top: r.top + (r.height - h) / 2, w, h, r };
            };
            stage.addEventListener('mousemove', (e) => {
                if (!main.naturalWidth) return;
                const b = renderedBox();
                const x = e.clientX - b.left, y = e.clientY - b.top;
                if (x < 0 || y < 0 || x > b.w || y > b.h) { lens.hidden = true; return; }
                lens.hidden = false;
                const size = lens.offsetWidth;
                lens.style.left = `${e.clientX - b.r.left - size / 2}px`;
                lens.style.top = `${e.clientY - b.r.top - size / 2}px`;
                lens.style.backgroundImage = `url("${main.src}")`;
                lens.style.backgroundSize = `${b.w * ZOOM}px ${b.h * ZOOM}px`;
                lens.style.backgroundPosition = `${-(x * ZOOM - size / 2)}px ${-(y * ZOOM - size / 2)}px`;
            });
            stage.addEventListener('mouseleave', () => { lens.hidden = true; });
        }

        // Swipe on the main image (touch).
        let sx = null;
        stage.addEventListener('touchstart', (e) => { if (e.touches.length === 1) sx = e.touches[0].clientX; }, { passive: true });
        stage.addEventListener('touchend', (e) => {
            if (sx === null) return;
            const dx = e.changedTouches[0].clientX - sx;
            sx = null;
            if (Math.abs(dx) > 50 && images.length > 1) show(index + (dx < 0 ? 1 : -1));
        }, { passive: true });

        // ── Fullscreen viewer ───────────────────────────────
        const open = () => {
            const box = document.createElement('div');
            box.className = 'fixed inset-0 z-[1000] flex flex-col bg-deep/95 text-white';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.setAttribute('aria-label', 'Product images');
            box.innerHTML = `
                <div class="flex items-center justify-between gap-2 p-3">
                    <span class="text-sm font-semibold" data-fs-counter></span>
                    <div class="flex items-center gap-1">
                        <button type="button" data-fs-out class="rounded-full p-2.5 hover:bg-white/10" aria-label="Zoom out">−</button>
                        <button type="button" data-fs-reset class="rounded-full px-3 py-2 text-sm hover:bg-white/10" aria-label="Reset zoom">100%</button>
                        <button type="button" data-fs-in class="rounded-full p-2.5 hover:bg-white/10" aria-label="Zoom in">+</button>
                        <button type="button" data-fs-close class="ml-2 rounded-full p-2.5 hover:bg-white/10" aria-label="Close">✕</button>
                    </div>
                </div>
                <div class="relative flex-1 touch-none overflow-hidden" data-fs-stage>
                    <img class="absolute left-1/2 top-1/2 max-h-full max-w-full select-none will-change-transform" draggable="false" data-fs-img>
                    ${images.length > 1 ? `
                    <button type="button" data-fs-prev class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/15 p-3 text-xl hover:bg-white/25" aria-label="Previous image">‹</button>
                    <button type="button" data-fs-next class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/15 p-3 text-xl hover:bg-white/25" aria-label="Next image">›</button>` : ''}
                </div>
                <p class="p-3 text-center text-xs text-white/60">Pinch or scroll to zoom · drag to move · double-tap to zoom · swipe for next</p>`;
            document.body.appendChild(box);
            document.body.style.overflow = 'hidden';
            const img = box.querySelector('[data-fs-img]');
            const fsStage = box.querySelector('[data-fs-stage]');
            const fsCounter = box.querySelector('[data-fs-counter]');
            let scale = 1, tx = 0, ty = 0;
            const MIN = 1, MAX = 5;
            const apply = () => {
                img.style.transform = `translate(-50%, -50%) translate(${tx}px, ${ty}px) scale(${scale})`;
                box.querySelector('[data-fs-reset]').textContent = `${Math.round(scale * 100)}%`;
                fsStage.style.cursor = scale > 1 ? 'grab' : 'zoom-in';
            };
            const clampPan = () => {
                const r = fsStage.getBoundingClientRect();
                const maxX = Math.max(0, (img.offsetWidth * scale - r.width) / 2);
                const maxY = Math.max(0, (img.offsetHeight * scale - r.height) / 2);
                tx = Math.max(-maxX, Math.min(maxX, tx));
                ty = Math.max(-maxY, Math.min(maxY, ty));
            };
            const zoomTo = (s) => { scale = Math.max(MIN, Math.min(MAX, s)); if (scale === 1) { tx = 0; ty = 0; } clampPan(); apply(); };
            const load = (i) => {
                index = (i + images.length) % images.length;
                img.src = images[index].src;
                img.alt = images[index].alt;
                fsCounter.textContent = `${index + 1} / ${images.length}`;
                scale = 1; tx = 0; ty = 0; apply();
                show(index);
            };
            const close = () => { box.remove(); document.body.style.overflow = ''; document.removeEventListener('keydown', onKey); root.querySelector('[data-open]')?.focus(); };
            const onKey = (e) => {
                if (e.key === 'Escape') close();
                else if (e.key === 'ArrowRight') load(index + 1);
                else if (e.key === 'ArrowLeft') load(index - 1);
                else if (e.key === '+' || e.key === '=') zoomTo(scale * 1.4);
                else if (e.key === '-') zoomTo(scale / 1.4);
            };
            document.addEventListener('keydown', onKey);
            box.querySelector('[data-fs-close]').addEventListener('click', close);
            box.querySelector('[data-fs-in]').addEventListener('click', () => zoomTo(scale * 1.4));
            box.querySelector('[data-fs-out]').addEventListener('click', () => zoomTo(scale / 1.4));
            box.querySelector('[data-fs-reset]').addEventListener('click', () => zoomTo(1));
            box.querySelector('[data-fs-prev]')?.addEventListener('click', () => load(index - 1));
            box.querySelector('[data-fs-next]')?.addEventListener('click', () => load(index + 1));
            fsStage.addEventListener('wheel', (e) => { e.preventDefault(); zoomTo(scale * (e.deltaY < 0 ? 1.15 : 1 / 1.15)); }, { passive: false });
            fsStage.addEventListener('dblclick', () => zoomTo(scale > 1 ? 1 : 2.5));

            // Pointer events: drag to pan, pinch to zoom, double-tap, swipe.
            const pts = new Map();
            let startDist = 0, startScale = 1, last = null, lastTap = 0, swipeStart = null;
            fsStage.addEventListener('pointerdown', (e) => {
                fsStage.setPointerCapture(e.pointerId);
                pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (pts.size === 2) {
                    const [a, b] = [...pts.values()];
                    startDist = Math.hypot(a.x - b.x, a.y - b.y); startScale = scale; swipeStart = null;
                } else {
                    last = { x: e.clientX, y: e.clientY };
                    swipeStart = scale === 1 ? { x: e.clientX, t: Date.now() } : null;
                    const now = Date.now();
                    if (e.pointerType === 'touch' && now - lastTap < 300) zoomTo(scale > 1 ? 1 : 2.5);
                    lastTap = now;
                }
            });
            fsStage.addEventListener('pointermove', (e) => {
                if (!pts.has(e.pointerId)) return;
                pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (pts.size === 2) {
                    const [a, b] = [...pts.values()];
                    zoomTo(startScale * Math.hypot(a.x - b.x, a.y - b.y) / (startDist || 1));
                } else if (scale > 1 && last) {
                    tx += e.clientX - last.x; ty += e.clientY - last.y;
                    last = { x: e.clientX, y: e.clientY };
                    clampPan(); apply();
                }
            });
            const end = (e) => {
                if (swipeStart && pts.size === 1 && images.length > 1) {
                    const dx = e.clientX - swipeStart.x;
                    if (Math.abs(dx) > 60 && Date.now() - swipeStart.t < 600) load(index + (dx < 0 ? 1 : -1));
                }
                pts.delete(e.pointerId);
                if (pts.size < 2) startDist = 0;
                if (!pts.size) { last = null; swipeStart = null; }
            };
            fsStage.addEventListener('pointerup', end);
            fsStage.addEventListener('pointercancel', end);

            load(index);
            box.querySelector('[data-fs-close]').focus();
        };

        root.querySelector('[data-open]')?.addEventListener('click', open);
        stage.addEventListener('click', open);
    });
})();
