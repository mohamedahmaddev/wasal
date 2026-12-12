{{-- One websocket connection per page. Pages subscribe through window.wasal;
     if the socket never connects every page keeps working on its own fallback. --}}
@php
    // This host has no socket server behind /app: Apache answers that path with
    // 404, and every page load of every visitor was asking for it. Unless a host
    // really runs Reverb behind a proxy, the browser is not asked to open a
    // socket, and the page keeps to the polling it already does every few
    // seconds. Set REALTIME_ENABLED=true where a socket server really exists.
    $realtimeOn = filter_var(env('REALTIME_ENABLED', app()->environment('local')), FILTER_VALIDATE_BOOL);
    $realtimeConfig = app()->environment('local')
        ? ['key' => env('REVERB_APP_KEY', 'wasal-key'), 'host' => '127.0.0.1', 'port' => (int) env('REVERB_PORT', 8080), 'tls' => false]
        : ['key' => env('REVERB_APP_KEY', 'wasal-key'), 'host' => request()->getHost(), 'port' => request()->getPort(), 'tls' => request()->isSecure()];
@endphp
<script>
// Notification sounds are made in the browser (Web Audio), so there is no file
// to download and nothing to pay for. The switch is per browser, kept in
// localStorage, and it is a plain on/off: no sound for your own messages.
//
// This block is echoed before the layout body, so the button is wired once the
// document has been parsed.
(function () {
    const KEY = 'wasal:sound';
    let ctx = null;
    let on = localStorage.getItem(KEY) !== 'off';

    const OPEN = '<path d="M4 9h3l5-4v14l-5-4H4z"/><path d="M16.5 8.5a5 5 0 0 1 0 7"/><path d="M19 6a9 9 0 0 1 0 12"/>';
    const SHUT = '<path d="M4 9h3l5-4v14l-5-4H4z"/><path d="m16 9 5 6M21 9l-5 6"/>';

    function paint() {
        document.querySelectorAll('[data-sound-toggle]').forEach(function (btn) {
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.style.color = on ? '' : 'var(--muted)';
        btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="ico shrink-0" aria-hidden="true">'
            + (on ? OPEN : SHUT) + '</svg>';
        btn.title = on ? @json(__('أصوات التنبيه مفتوحة')) : @json(__('أصوات التنبيه مقفولة'));
        });
    }

    function audio() {
        if (! ctx) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (! AC) return null;
            try { ctx = new AC(); } catch (e) { return null; }
        }
        if (ctx.state === 'suspended') { try { ctx.resume(); } catch (e) {} }
        return ctx;
    }

    // Loud on purpose (heard from across a room): bright square-ish notes, near full gain, about a second long.
    // The device's own volume still decides how loud it really is.
    function tones(list, type, peak) {
        const c = audio();
        if (! c) return;
        const comp = c.createDynamicsCompressor();
        comp.connect(c.destination);
        const t0 = c.currentTime;
        list.forEach(function (n) {
            const o = c.createOscillator();
            const g = c.createGain();
            o.type = type;
            o.frequency.value = n[0];
            g.gain.setValueAtTime(0.0001, t0 + n[1]);
            g.gain.exponentialRampToValueAtTime(peak, t0 + n[1] + 0.01);
            g.gain.setValueAtTime(peak, t0 + n[1] + n[2] * 0.7);
            g.gain.exponentialRampToValueAtTime(0.0001, t0 + n[1] + n[2]);
            o.connect(g); g.connect(comp);
            o.start(t0 + n[1]);
            o.stop(t0 + n[1] + n[2] + 0.03);
        });
    }

    window.wasalPing = function () {
        if (! on) return;
        tones([[1568, 0, 0.18], [2093, 0.2, 0.18], [1568, 0.4, 0.18], [2093, 0.6, 0.3]], 'square', 0.55);
    };

    // A softer, rounder "pop" for chat messages (a different tone from the alert ping).
    window.wasalMessagePing = function () {
        if (! on) return;
        tones([[1319, 0, 0.16], [1760, 0.17, 0.16], [2349, 0.34, 0.16], [1760, 0.51, 0.16], [2349, 0.68, 0.3]], 'square', 0.6);
    };

    // A very soft double tick when the other person starts typing (same mute switch).
    window.wasalTypingTick = function () {
        if (! on) return;
        const c = audio();
        if (! c) return;
        const t0 = c.currentTime;
        [0, 0.09].forEach(function (d) {
            const o = c.createOscillator();
            const g = c.createGain();
            o.type = 'sine';
            o.frequency.value = 1500;
            g.gain.setValueAtTime(0.0001, t0 + d);
            g.gain.exponentialRampToValueAtTime(0.05, t0 + d + 0.006);
            g.gain.exponentialRampToValueAtTime(0.0001, t0 + d + 0.05);
            o.connect(g); g.connect(c.destination);
            o.start(t0 + d);
            o.stop(t0 + d + 0.06);
        });
    };

    function init() {
        document.querySelectorAll('[data-sound-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            on = ! on;
            try { localStorage.setItem(KEY, on ? 'on' : 'off'); } catch (e) {}
            paint();
            if (on) window.wasalPing();     // hear it right away when you turn it on
        });
        });

        paint();

        // Browsers keep audio asleep until the page has been touched once.
        // Not {once}: a first touch on a non-gesture event can leave it suspended, so keep trying until running.
        function unlock() {
            const c = audio();
            if (c && c.state === 'running') {
                ['pointerdown', 'keydown', 'touchstart', 'click'].forEach(function (ev) { document.removeEventListener(ev, unlock, true); });
            }
        }
        ['pointerdown', 'keydown', 'touchstart', 'click'].forEach(function (ev) {
            document.addEventListener(ev, unlock, {capture: true, passive: true});
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
<script>
// Inside the Android app (a Capacitor shell around this site): ask for the device permissions once,
// let settings show them, and raise a phone notification for a new alert while the app is in the background.
(function () {
    const cap = window.Capacitor;
    if (! cap || ! cap.isNativePlatform || ! cap.isNativePlatform()) return;
    const native = (cap.Plugins || {}).WasalNative;
    if (! native) return;
    window.wasalNative = native;

    const LABELS = {location: @json(__('الموقع')), camera: @json(__('الكاميرا')), microphone: @json(__('المايك')), notifications: @json(__('الإشعارات'))};
    const STATES = {granted: @json(__('مفعّل')), denied: @json(__('مرفوض')), prompt: @json(__('لسه ما اتطلبش')), 'prompt-with-rationale': @json(__('لسه ما اتطلبش'))};

    function paint(st) {
        const box = document.getElementById('app-permissions');
        if (! box) return;
        box.style.display = '';
        const list = box.querySelector('[data-perm-list]');
        list.innerHTML = '';
        Object.keys(LABELS).forEach(function (k) {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between';
            const a = document.createElement('span'); a.textContent = LABELS[k];
            const b = document.createElement('b'); b.textContent = STATES[st[k]] || st[k];
            b.style.color = st[k] === 'granted' ? '#34d399' : (st[k] === 'denied' ? '#fb7185' : 'var(--muted)');
            row.appendChild(a); row.appendChild(b); list.appendChild(row);
        });
    }

    const refresh = function () { return native.checkAll().then(paint).catch(function () {}); };
    document.addEventListener('DOMContentLoaded', function () {
        refresh();
        const box = document.getElementById('app-permissions');
        if (box) {
            box.querySelector('[data-perm-request]').addEventListener('click', function () { native.requestAll().then(paint).catch(function () {}); });
            box.querySelector('[data-perm-settings]').addEventListener('click', function () { native.openSettings(); });
        }
        // First launch: ask once, so camera, mic, location and alerts work without a hunt through settings.
        try {
            if (! localStorage.getItem('wasal:perms-asked')) {
                localStorage.setItem('wasal:perms-asked', '1');
                setTimeout(function () { native.requestAll().then(paint).catch(function () {}); }, 1500);
            }
        } catch (e) {}
    });
    document.addEventListener('visibilitychange', function () { if (! document.hidden) refresh(); });

    // A phone notification for a new alert or message when the app is not on screen.
    // The text is generic on purpose: a lock screen must not show what a private chat says.
    window.wasalNotifyNative = function (kind) {
        const ln = (cap.Plugins || {}).LocalNotifications;
        if (! ln || ! document.hidden) return;
        ln.schedule({notifications: [{
            id: Math.floor(Date.now() % 2000000000),
            title: @json(__('وصال')),
            body: kind === 'message' ? @json(__('رسالة جديدة')) : @json(__('إشعار جديد')),
            schedule: {at: new Date(Date.now() + 300)},
        }]}).catch(function () {});
    };
})();
</script>
@if($realtimeOn)
<script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
@endif
<script>
(function () {
    const meId = @json(auth()->id());
    const csrf = document.querySelector('meta[name=csrf-token]')?.content
        || document.querySelector('input[name=_token]')?.value || '';
    // Production serves the socket from the site's own origin (nginx proxies
    // /app to Reverb). `artisan serve` cannot proxy, so local dev points at 8080.
    const cfg = @json($realtimeConfig);

    const api = {connected: false, pusher: null, subscribe: function () { return false; }};
    window.wasal = api;

    if (! meId) return;

    // Without a socket server every subscribe below quietly returns false, and
    // the polling further down is what keeps the badges and the ring honest.
    if (@json($realtimeOn) && typeof Pusher !== 'undefined') {
        try {
            api.pusher = new Pusher(cfg.key, {
                cluster: 'mt1',            // pusher-js requires it even when wsHost is set
                wsHost: cfg.host,
                wsPort: cfg.port,
                wssPort: cfg.port,
                forceTLS: cfg.tls,
                enabledTransports: ['ws', 'wss'],
                disableStats: true,
                channelAuthorization: {endpoint: '/broadcasting/auth', headers: {'X-CSRF-TOKEN': csrf}},
            });
        } catch (e) {
            api.pusher = null;
        }
    }

    if (api.pusher) {
        api.pusher.connection.bind('state_change', function (states) {
            api.connected = states.current === 'connected';
            document.dispatchEvent(new CustomEvent('wasal:socket', {detail: api.connected}));
        });
    }

    // Public channels (a post's live counts, the new-post ping) need no auth.
    api.subscribePublic = function (name, event, handler) {
        try {
            return api.pusher.subscribe(name).bind(event, handler);
        } catch (e) {
            return false;
        }
    };

    // The raw private channel, for client events (a typing whisper).
    api.channel = function (name) {
        try {
            return api.pusher.subscribe('private-' + name);
        } catch (e) {
            return null;
        }
    };

    api.subscribe = function (name, event, handler) {
        try {
            return api.pusher.subscribe('private-' + name).bind(event, handler);
        } catch (e) {
            return false;
        }
    };

    // Notifications: keep the bell badge honest without a reload.
    function setBadge(count) {
        document.querySelectorAll('[data-nav="notifications"]').forEach(function (link) {
            let dot = link.querySelector('.dot');
            if (count > 0) {
                if (! dot) {
                    dot = document.createElement('span');
                    dot.className = 'dot';
                    link.appendChild(dot);
                }
                dot.textContent = count;
            } else if (dot) {
                dot.remove();
            }
        });
    }

    // Messages: the chat icon badge follows the websocket too.
    function setChatBadge(count) {
        document.querySelectorAll('[data-nav="chat.index"]').forEach(function (link) {
            let dot = link.querySelector('.dot');
            if (count > 0) {
                if (! dot) {
                    dot = document.createElement('span');
                    dot.className = 'dot';
                    link.appendChild(dot);
                }
                dot.textContent = count;
            } else if (dot) {
                dot.remove();
            }
        });
    }
    window.wasalChatBadge = setChatBadge;

    // Safety net when the websocket is down or asleep (phone in the pocket, flaky network):
    // ask the server for the unread counts every few seconds while the page is open and, if the
    // count went up without the socket having said so, show the badge and play the sound anyway.
    let lastChat = null, lastNotes = null, pollInFlight = false;
    function pollCounts() {
        if (document.hidden && ! window.wasalNotifyNative) return;
        // One poll at a time. On a slow host a request can outlive the eight second
        // timer, and the extra ones queue up behind each other until everything on
        // the page waits: that is what made the forward list look dead. Skip a tick.
        if (pollInFlight) return;
        pollInFlight = true;
        fetch(@json(route('chat.unread')), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
                if (! d) return;
                if (lastChat !== null && d.count > lastChat) {
                    if (location.pathname.indexOf('/chat/@') !== 0 && window.wasalMessagePing) window.wasalMessagePing();
                    if (window.wasalNotifyNative) window.wasalNotifyNative('message');
                    document.dispatchEvent(new CustomEvent('wasal:message', {detail: {polled: true}}));
                }
                lastChat = d.count;
                if (location.pathname.indexOf('/chat/@') !== 0) setChatBadge(d.count);
                if (typeof d.notifications === 'number') {
                    if (lastNotes !== null && d.notifications > lastNotes) {
                        if (window.wasalPing) window.wasalPing();
                        if (window.wasalNotifyNative) window.wasalNotifyNative('alert');
                    }
                    lastNotes = d.notifications;
                    setBadge(d.notifications);
                }
            }).catch(function () {}).finally(function () { pollInFlight = false; });
    }
    pollCounts();
    setInterval(pollCounts, 8000);
    document.addEventListener('visibilitychange', function () { if (! document.hidden) pollCounts(); });

    api.subscribe('chat.' + meId, 'App\\Events\\MessageSent', function (payload) {
        if (payload.receiver_id !== meId) return;       // my own send or my reaction on their message
        // The open chat page rings for its own conversation; everywhere else (home, feed...) ring here.
        lastChat = payload.receiver_unread;
        document.dispatchEvent(new CustomEvent('wasal:message', {detail: payload}));
        if (location.pathname.indexOf('/chat/@') !== 0 && window.wasalMessagePing) window.wasalMessagePing();
        if (window.wasalNotifyNative) window.wasalNotifyNative('message');
        const openWithSender = location.pathname.indexOf('/chat/@') === 0;
        if (! openWithSender) { setChatBadge(payload.receiver_unread); return; }
        // Reading this conversation right now: the page marks it read, so ask for the real count.
        setTimeout(function () {
            fetch(@json(route('chat.unread')), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
                .then(function (r) { return r.json(); }).then(function (d) { setChatBadge(d.count); }).catch(function () {});
        }, 1800);
    });

    // The other person read my messages: turn the single tick into two without waiting for a poll.
    api.subscribe('chat.' + meId, 'App\\Events\\MessagesRead', function (payload) {
        document.dispatchEvent(new CustomEvent('wasal:read', {detail: payload}));
        document.querySelectorAll('.msg-row[data-mine="1"]:not([data-deleted])').forEach(function (row) {
            const t = row.querySelector('.text-\\[10px\\]');
            if (t && /✓\s*$/.test(t.textContent) && t.textContent.indexOf('✓✓') === -1) {
                t.innerHTML = t.innerHTML.replace('✓', '✓✓');
            }
        });
    });

    // A post's counts move for everyone looking at it.
    document.querySelectorAll('[data-post-id]').forEach(function (card) {
        const id = card.getAttribute('data-post-id');
        api.subscribePublic('post.' + id, 'App\\Events\\PostEngagement', function (payload) {
            if (payload.actor_id === meId) return;      // my own click already showed
            const like = card.querySelector('[data-like] .count');
            const comments = card.querySelector('.ccount');
            const reposts = card.querySelector('[data-repost] .count');
            if (like) like.textContent = payload.likes;
            if (comments) comments.textContent = payload.comments;
            if (reposts) reposts.textContent = payload.reposts;
        });
    });

    // A new post: offer a refresh instead of silently sitting on old content.
    api.subscribePublic('feed', 'App\\Events\\FeedPostCreated', function (payload) {
        if (payload.author_id === meId) return;
        if (location.pathname !== '/') return;
        const main = document.querySelector('main');
        if (! main || document.getElementById('new-posts')) return;
        const b = document.createElement('button');
        b.type = 'button';
        b.id = 'new-posts';
        b.className = 'btn';
        b.style.cssText = 'position:sticky;top:76px;z-index:40;margin:0 auto;display:flex;width:max-content';
        b.textContent = @json(__('فيه بوستات جديدة — اضغط للتحديث'));
        b.addEventListener('click', async function () {
            b.disabled = true;
            b.textContent = @json(__('بيجيب الجديد...'));
            try {
                const res = await fetch(location.pathname + location.search, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
                if (! res.ok) throw new Error('http ' + res.status);
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                const first = document.querySelector('article[data-post-id]');
                if (! first) throw new Error('no feed');
                const have = {};
                document.querySelectorAll('article[data-post-id]').forEach(function (a) { have[a.dataset.postId] = 1; });
                const fresh = Array.prototype.slice.call(doc.querySelectorAll('article[data-post-id]'))
                    .filter(function (a) { return ! have[a.dataset.postId]; });
                if (! fresh.length) { b.remove(); return; }
                // Newest first: the page lists newest at the top, so insert in reverse.
                fresh.reverse().forEach(function (node) {
                    first.parentElement.insertBefore(document.importNode(node, true), first);
                });
                b.remove();
            } catch (err) {
                location.reload();          // the safe way out
            }
        });
        main.prepend(b);
    });

    api.subscribe('user.' + meId, 'App\\Events\\NotificationCreated', function (payload) {
        setBadge(payload.unread_count);
        lastNotes = payload.unread_count;
        if (window.wasalPing) window.wasalPing();
        if (window.wasalNotifyNative) window.wasalNotifyNative('alert');

        const host = document.getElementById('toasts');
        if (! host) return;

        const el = document.createElement('a');
        el.href = payload.url || '#';
        el.className = 'glass glass-hover p-3 flex items-center gap-2 text-sm';
        el.style.cssText = 'position:fixed;bottom:84px;inset-inline-start:16px;z-index:60;max-width:320px';
        el.textContent = payload.message;
        host.appendChild(el);
        setTimeout(function () { el.remove(); }, 6000);
    });
})();
</script>
