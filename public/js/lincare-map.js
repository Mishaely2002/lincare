/*
 * LinCare delivery maps (Leaflet + OpenStreetMap). No build step, no paid APIs.
 *
 *  [data-gps-share]  customer: "Share my location" → preview → save (POST) or fill checkout fields
 *  [data-gps-live]   customer: optional live sharing while this page stays open
 *  [data-live-map]   rider / Customer Care: shared pin + live position (WebSocket, polling fallback)
 *  [data-static-map] read-only map of one point (customer's own order page)
 *
 * Coordinates are sent only in POST bodies to the signed-in user's own order endpoints.
 */
(function () {
    'use strict';

    var CFG = window.LC_MAP || {};
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; };

    // ── Small helpers ─────────────────────────────────────────────
    function $(root, sel) { return root.querySelector(sel); }
    function show(el, on) { if (el) { el.hidden = !on; } }
    function text(el, value) { if (el) { el.textContent = value; } }
    function metres(m) { return m == null ? 'unknown' : (m >= 1000 ? (m / 1000).toFixed(1) + ' km' : Math.round(m) + ' m'); }
    // Show times in the store's timezone (East Africa Time), whatever the device is set to.
    function fmt(iso, opts) {
        if (CFG.timezone) { opts.timeZone = CFG.timezone; }
        try { return new Date(iso).toLocaleString([], opts); } catch (e) { delete opts.timeZone; return new Date(iso).toLocaleString([], opts); }
    }
    function ago(iso) {
        if (!iso) { return '—'; }
        var s = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
        if (s < 60) { return s + ' s ago'; }
        if (s < 3600) { return Math.round(s / 60) + ' min ago'; }
        return fmt(iso, { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
    }
    function clock(iso) { return iso ? fmt(iso, { hour: '2-digit', minute: '2-digit' }) : '—'; }

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body || {})
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (data) { data.__status = r.status; return data; });
        });
    }

    function geoProblem(err) {
        if (!err) { return 'Your location could not be read.'; }
        if (err.code === 1) { return 'Location permission was denied. Allow location for this site in your browser settings (tap the lock icon next to the address), then try again.'; }
        if (err.code === 2) { return 'Your phone could not find a GPS signal. Turn on Location / GPS, move near a window or outside, and try again.'; }
        if (err.code === 3) { return 'Finding your location took too long. Please try again outdoors or near a window.'; }
        return err.message || 'Your location could not be read.';
    }
    function geoUnavailable() {
        if (!('geolocation' in navigator)) { return 'This browser cannot share a location. Please type your landmark and directions instead.'; }
        if (window.isSecureContext === false) { return 'Location sharing needs a secure (https://) connection. Please contact Customer Care to confirm your location by phone.'; }
        return null;
    }

    // ── Map wrapper ───────────────────────────────────────────────
    function makeMap(el, opts) {
        opts = opts || {};
        var center = opts.center || CFG.center || [-6.7924, 39.2083];
        var map = L.map(el, { scrollWheelZoom: false, zoomControl: true, attributionControl: true }).setView(center, opts.zoom || 12);
        L.tileLayer((CFG.tiles || {}).url || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: (CFG.tiles || {}).maxZoom || 19,
            attribution: (CFG.tiles || {}).attribution || '&copy; OpenStreetMap contributors'
        }).addTo(map);
        // Containers that were hidden when the map was created need a size refresh.
        setTimeout(function () { map.invalidateSize(); }, 200);

        var layers = { pin: null, pinCircle: null, live: null, liveCircle: null };
        return {
            map: map,
            setPin: function (p, label) {
                if (layers.pin) { map.removeLayer(layers.pin); map.removeLayer(layers.pinCircle); layers.pin = null; }
                if (!p) { return; }
                layers.pinCircle = L.circle([p.lat, p.lng], { radius: Math.max(5, p.accuracy || 0), color: '#0B2FC9', weight: 1, fillOpacity: 0.12 }).addTo(map);
                layers.pin = L.marker([p.lat, p.lng], { icon: L.divIcon({ className: 'lc-map-pin', html: '<span></span>', iconSize: [28, 38], iconAnchor: [14, 36] }), title: label || 'Delivery location' }).addTo(map);
                if (label) { layers.pin.bindTooltip(label); }
            },
            setLive: function (p) {
                if (layers.live) { map.removeLayer(layers.live); map.removeLayer(layers.liveCircle); layers.live = null; }
                if (!p) { return; }
                layers.liveCircle = L.circle([p.lat, p.lng], { radius: Math.max(5, p.accuracy || 0), color: '#E30613', weight: 1, fillOpacity: 0.10 }).addTo(map);
                layers.live = L.marker([p.lat, p.lng], { icon: L.divIcon({ className: 'lc-map-live', html: '<span></span>', iconSize: [22, 22], iconAnchor: [11, 11] }), title: 'Customer live location' }).addTo(map);
            },
            fit: function () {
                var pts = [];
                if (layers.pin) { pts.push(layers.pin.getLatLng()); }
                if (layers.live) { pts.push(layers.live.getLatLng()); }
                if (pts.length === 1) { map.setView(pts[0], 17); }
                else if (pts.length > 1) { map.fitBounds(L.latLngBounds(pts).pad(0.4), { maxZoom: 17 }); }
            }
        };
    }

    // Navigation links (native maps app / OpenStreetMap). Built only in the rider's own page.
    function setNavigation(root, p) {
        var nav = $(root, '[data-nav]');
        if (!nav) { return; }
        show(nav, !!p);
        if (!p) { return; }
        var ll = p.lat.toFixed(6) + ',' + p.lng.toFixed(6);
        var ios = /iPad|iPhone|iPod/.test(navigator.userAgent);
        var primary = $(nav, '[data-nav-primary]');
        if (primary) { primary.href = ios ? 'https://maps.apple.com/?daddr=' + ll : 'geo:' + ll + '?q=' + ll + '(Delivery)'; }
        var osm = $(nav, '[data-nav-osm]');
        if (osm) { osm.href = 'https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=%3B' + encodeURIComponent(ll); }
    }

    // ── Customer: share a pin ─────────────────────────────────────
    function initShare(root) {
        var mode = root.getAttribute('data-mode') || 'post';          // post | form
        // Form mode fills hidden inputs named <prefix>latitude etc. Checkout uses "gps_"; saved addresses use "".
        var prefix = root.hasAttribute('data-prefix') ? root.getAttribute('data-prefix') : 'gps_';
        var FIELDS = ['latitude', 'longitude', 'accuracy', 'captured_at'];
        var url = root.getAttribute('data-url');
        var btn = $(root, '[data-share-btn]');
        var status = $(root, '[data-share-status]');
        var preview = $(root, '[data-share-preview]');
        var mapEl = $(root, '[data-share-map]');
        var details = $(root, '[data-share-details]');
        var saveBtn = $(root, '[data-share-save]');
        var acc = $(root, '[data-share-accuracy]');
        var mapObj = null, fix = null;

        function setStatus(msg, tone) { if (status) { status.textContent = msg; status.className = 'lc-gps-status' + (tone ? ' lc-gps-status--' + tone : ''); show(status, !!msg); } }

        var existing = root.getAttribute('data-existing');
        if (existing) {
            try {
                var p = JSON.parse(existing);
                if (p && p.lat) { show(preview, true); mapObj = makeMap(mapEl, { center: [p.lat, p.lng], zoom: 16 }); mapObj.setPin(p, 'Your saved location'); mapObj.fit(); }
            } catch (e) { /* ignore */ }
        }

        if (!btn) { return; }
        btn.addEventListener('click', function () {
            var problem = geoUnavailable();
            if (problem) { setStatus(problem, 'bad'); return; }
            btn.disabled = true;
            setStatus('Finding your location… allow location access if your browser asks.', 'info');
            navigator.geolocation.getCurrentPosition(function (pos) {
                btn.disabled = false;
                fix = { latitude: pos.coords.latitude, longitude: pos.coords.longitude, accuracy: pos.coords.accuracy, captured_at: pos.timestamp || Date.now() };
                show(preview, true);
                if (!mapObj) { mapObj = makeMap(mapEl, { center: [fix.latitude, fix.longitude], zoom: 16 }); }
                mapObj.setPin({ lat: fix.latitude, lng: fix.longitude, accuracy: fix.accuracy }, 'Your location');
                mapObj.fit();
                setTimeout(function () { mapObj.map.invalidateSize(); mapObj.fit(); }, 250);
                text(acc, 'Accuracy about ' + metres(fix.accuracy));
                if (fix.accuracy > (CFG.maxAccuracy || 3000)) {
                    setStatus('The location is too imprecise (' + metres(fix.accuracy) + '). Turn on GPS and try again near a window or outside.', 'bad');
                    if (saveBtn) { saveBtn.disabled = true; }
                    return;
                }
                if (saveBtn) { saveBtn.disabled = false; }
                setStatus(fix.accuracy > (CFG.warnAccuracy || 100)
                    ? 'Location found, but only to about ' + metres(fix.accuracy) + '. For a better pin, try again outdoors — or add a landmark below.'
                    : 'Location found. Check the pin is right, then ' + (mode === 'form' ? (root.getAttribute('data-done') || 'continue.') : 'save it.'), fix.accuracy > (CFG.warnAccuracy || 100) ? 'warn' : 'ok');
                show(details, true);
                if (mode === 'form') {
                    FIELDS.forEach(function (k) {
                        var input = root.querySelector('input[name="' + prefix + k + '"]');
                        if (input) { input.value = fix[k]; }
                    });
                    btn.textContent = 'Update my location';
                }
            }, function (err) {
                btn.disabled = false;
                setStatus(geoProblem(err), 'bad');
            }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
        });

        // data-auto: ask for the location as soon as the form opens. The browser shows its own
        // "Allow / Block" prompt (or fills the pin straight away if already allowed); nothing is
        // read without that permission. If it was blocked before, explain how to re-enable it.
        if (root.hasAttribute('data-auto') && !geoUnavailable()) {
            var autoLocate = function () { btn.click(); };
            if (navigator.permissions && navigator.permissions.query) {
                navigator.permissions.query({ name: 'geolocation' }).then(function (p) {
                    if (p.state === 'denied') { setStatus(geoProblem({ code: 1 }), 'warn'); } else { autoLocate(); }
                }, autoLocate);
            } else {
                autoLocate();
            }
        }

        var clear = $(root, '[data-share-clear]');
        if (clear) {
            clear.addEventListener('click', function () {
                FIELDS.forEach(function (k) { var i = root.querySelector('input[name="' + prefix + k + '"]'); if (i) { i.value = ''; } });
                clear.hidden = true;
                show(preview, false); setStatus('Location removed. You can still deliver with the address above.', 'info');
            });
        }

        if (saveBtn && mode === 'post') {
            saveBtn.addEventListener('click', function () {
                if (!fix) { return; }
                saveBtn.disabled = true;
                var body = Object.assign({}, fix, {
                    landmark: ($(root, '[name="gps_landmark"]') || {}).value || null,
                    directions: ($(root, '[name="gps_directions"]') || {}).value || null
                });
                post(url, body).then(function (r) {
                    saveBtn.disabled = false;
                    if (r.ok) {
                        setStatus(r.message || 'Location saved.', 'ok');
                        var badge = $(root, '[data-share-badge]');
                        if (badge && r.pin) { badge.textContent = r.pin.status_label; badge.className = 'lc-pill-status lc-pill-status--warn'; }
                        show(details, false);
                    } else {
                        setStatus(r.message || (r.__status === 429 ? 'Too many attempts. Please wait a minute.' : 'The location could not be saved.'), 'bad');
                    }
                }).catch(function () { saveBtn.disabled = false; setStatus('No connection. Check your internet and try again.', 'bad'); });
            });
        }
    }

    // ── Customer: live sharing (only while this page is open) ─────
    function initLive(root) {
        var startUrl = root.getAttribute('data-start'), updateUrl = root.getAttribute('data-update'), stopUrl = root.getAttribute('data-stop');
        var startBtn = $(root, '[data-live-start]'), stopBtn = $(root, '[data-live-stop]');
        var status = $(root, '[data-live-status]'), meta = $(root, '[data-live-meta]');
        var watchId = null, lastSent = 0, sending = false, expiresAt = null, timer = null, lastFix = null;
        var minGap = ((CFG.live || {}).minInterval || 5) * 1000;

        function setStatus(msg, tone) { if (status) { status.textContent = msg; status.className = 'lc-gps-status' + (tone ? ' lc-gps-status--' + tone : ''); show(status, !!msg); } }
        function running(on) { show(startBtn, !on); show(stopBtn, on); root.classList.toggle('is-live', on); }
        function tick() {
            if (!expiresAt) { return; }
            var left = Math.max(0, Math.round((new Date(expiresAt).getTime() - Date.now()) / 60000));
            text(meta, (lastFix ? 'Last sent ' + ago(lastFix) + ' · ' : '') + 'stops automatically in ' + left + ' min');
            if (Date.now() >= new Date(expiresAt).getTime()) { halt('Live sharing ended after the time limit. Start again if the rider still needs it.', 'info', false); }
        }
        function halt(msg, tone, notify) {
            if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
            if (timer) { clearInterval(timer); timer = null; }
            running(false); text(meta, '');
            if (notify) { post(stopUrl, {}); }
            setStatus(msg, tone);
        }
        function send(pos) {
            var now = Date.now();
            if (sending || now - lastSent < minGap) { return; }
            sending = true; lastSent = now;
            post(updateUrl, {
                latitude: pos.coords.latitude, longitude: pos.coords.longitude, accuracy: pos.coords.accuracy,
                heading: pos.coords.heading, speed: pos.coords.speed, captured_at: pos.timestamp || now
            }).then(function (r) {
                sending = false;
                if (r.__status === 409) { halt(r.message || 'Live sharing has stopped.', 'info', false); return; }
                if (r.__status === 429) { lastSent = Date.now() + 10000; return; }        // back off
                if (!r.ok) { setStatus(r.message || 'This position could not be sent.', 'warn'); return; }
                if (r.stored) { lastFix = new Date().toISOString(); }
                setStatus('Sharing live — keep this page open. Accuracy about ' + metres(pos.coords.accuracy) + '.', 'ok');
                if (r.live && r.live.expires_at) { expiresAt = r.live.expires_at; }
                tick();
            }).catch(function () { sending = false; setStatus('Connection lost — trying again…', 'warn'); });
        }

        if (startBtn) {
            startBtn.addEventListener('click', function () {
                var problem = geoUnavailable();
                if (problem) { setStatus(problem, 'bad'); return; }
                startBtn.disabled = true;
                setStatus('Starting… allow location access if your browser asks.', 'info');
                post(startUrl, {}).then(function (r) {
                    startBtn.disabled = false;
                    if (!r.ok) { setStatus(r.message || 'Live sharing could not start.', 'bad'); return; }
                    expiresAt = r.live && r.live.expires_at;
                    if (r.min_interval_seconds) { minGap = r.min_interval_seconds * 1000; }
                    running(true);
                    timer = setInterval(tick, 15000); tick();
                    watchId = navigator.geolocation.watchPosition(send, function (err) {
                        if (err.code === 1) { halt(geoProblem(err), 'bad', true); }
                        else { setStatus('GPS signal lost — waiting for your phone to find you again…', 'warn'); }
                    }, { enableHighAccuracy: true, maximumAge: 5000, timeout: 30000 });
                }).catch(function () { startBtn.disabled = false; setStatus('No connection. Check your internet and try again.', 'bad'); });
            });
        }
        if (stopBtn) { stopBtn.addEventListener('click', function () { halt('Live sharing stopped.', 'info', true); }); }

        // Browsers pause location in the background: say so honestly, and end the session when the page closes.
        document.addEventListener('visibilitychange', function () {
            if (watchId !== null && document.visibilityState === 'hidden') { setStatus('Paused while this page is in the background. Come back to this page to keep sharing.', 'warn'); }
        });
        window.addEventListener('pagehide', function () {
            if (watchId === null || !navigator.sendBeacon) { return; }
            var fd = new FormData(); fd.append('_token', csrf());
            navigator.sendBeacon(stopUrl, fd);
        });
    }

    // ── Rider / Customer Care: live map ───────────────────────────
    function initLiveMap(root) {
        var feedUrl = root.getAttribute('data-feed');
        var channel = root.getAttribute('data-channel');
        var mapObj = makeMap($(root, '[data-map]'));
        var pinInfo = $(root, '[data-pin-info]'), liveInfo = $(root, '[data-live-info]'), empty = $(root, '[data-map-empty]');
        var state = { pin: null, live: null }, pollTimer = null, echoOk = false, firstFit = true;
        var pollEvery = ((CFG.live || {}).poll || 10) * 1000;

        function render() {
            mapObj.setPin(state.pin, state.pin ? 'Shared pin · ' + state.pin.status_label : null);
            var live = state.live && state.live.status === 'active' ? state.live.point : null;
            mapObj.setLive(live);
            show(empty, !state.pin && !live);
            if (state.pin) {
                text(pinInfo, 'Shared pin: ' + state.pin.status_label + ' · accuracy ' + metres(state.pin.accuracy) + ' · ' + ago(state.pin.at)
                    + (state.pin.landmark ? ' · Landmark: ' + state.pin.landmark : ''));
            } else { text(pinInfo, 'The customer has not shared a GPS pin yet. Use the address and call the customer.'); }
            if (state.live && state.live.status === 'active') {
                text(liveInfo, live ? 'LIVE · updated ' + ago(live.at) + ' · accuracy ' + metres(live.accuracy) + ' · until ' + clock(state.live.expires_at) : 'LIVE sharing started — waiting for the first position…');
                liveInfo.className = 'lc-live-badge is-on';
            } else {
                text(liveInfo, state.live ? 'Live sharing: ' + state.live.status_label : 'Live sharing: off');
                liveInfo.className = 'lc-live-badge';
            }
            setNavigation(root, live || state.pin);
            if (firstFit && (state.pin || live)) { mapObj.fit(); firstFit = false; }
        }
        function load() {
            if (document.visibilityState === 'hidden') { return; }
            fetch(feedUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) { if (d) { state.pin = d.pin; state.live = d.live; render(); } })
                .catch(function () { /* next poll */ });
        }
        function schedule() {
            if (pollTimer) { clearInterval(pollTimer); }
            pollTimer = setInterval(load, echoOk ? Math.max(30000, pollEvery) : pollEvery);   // WebSocket on: slow safety refresh
        }
        load(); schedule();
        setInterval(render, 15000);                                                     // keep "x s ago" fresh
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') { load(); } });

        // Real-time (Laravel Reverb) when configured.
        if (CFG.echo && window.EchoFactory && channel) {
            try {
                var echo = new window.EchoFactory(Object.assign({}, CFG.echo, { auth: { headers: { 'X-CSRF-TOKEN': csrf() } } }));
                echo.private(channel).listen('.location.changed', function (e) {
                    if (e.kind === 'pin') { state.pin = e.pin; }
                    else { state.live = { session: e.session, status: e.status, status_label: e.status_label, expires_at: e.expires_at, point: e.point }; }
                    render();
                });
                var conn = echo.connector && echo.connector.pusher && echo.connector.pusher.connection;
                if (conn) {
                    conn.bind('connected', function () { echoOk = true; schedule(); root.classList.add('is-realtime'); });
                    conn.bind('unavailable', function () { echoOk = false; schedule(); root.classList.remove('is-realtime'); });
                    conn.bind('failed', function () { echoOk = false; schedule(); root.classList.remove('is-realtime'); });
                }
            } catch (e) { /* polling keeps working */ }
        }
    }

    function initStatic(root) {
        try {
            var p = JSON.parse(root.getAttribute('data-point'));
            var m = makeMap(root, { center: [p.lat, p.lng], zoom: 16 });
            m.setPin(p, root.getAttribute('data-label') || 'Location'); m.fit();
        } catch (e) { /* ignore */ }
    }

    function boot(scope) {
        if (!window.L) { return; }
        (scope || document).querySelectorAll('[data-gps-share]:not([data-lc-ready])').forEach(function (el) { el.setAttribute('data-lc-ready', '1'); initShare(el); });
        (scope || document).querySelectorAll('[data-gps-live]:not([data-lc-ready])').forEach(function (el) { el.setAttribute('data-lc-ready', '1'); initLive(el); });
        (scope || document).querySelectorAll('[data-live-map]:not([data-lc-ready])').forEach(function (el) { el.setAttribute('data-lc-ready', '1'); initLiveMap(el); });
        (scope || document).querySelectorAll('[data-static-map]:not([data-lc-ready])').forEach(function (el) { el.setAttribute('data-lc-ready', '1'); initStatic(el); });
    }

    window.LCMap = { boot: boot, ago: ago, metres: metres };
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { boot(); }); } else { boot(); }
    // Filament / Livewire pages render sections after navigation.
    document.addEventListener('livewire:navigated', function () { boot(); });
})();
