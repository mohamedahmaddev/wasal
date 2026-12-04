{{-- One websocket connection per page. Pages subscribe through window.wasal;
     if the socket never connects every page keeps working on its own fallback. --}}
@php
    $realtimeConfig = app()->environment('local')
        ? ['key' => env('REVERB_APP_KEY', 'wasal-key'), 'host' => '127.0.0.1', 'port' => (int) env('REVERB_PORT', 8080), 'tls' => false]
        : ['key' => env('REVERB_APP_KEY', 'wasal-key'), 'host' => request()->getHost(), 'port' => request()->getPort(), 'tls' => request()->isSecure()];
@endphp
<script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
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

    if (! meId || typeof Pusher === 'undefined') return;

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
        return;
    }

    api.pusher.connection.bind('state_change', function (states) {
        api.connected = states.current === 'connected';
        document.dispatchEvent(new CustomEvent('wasal:socket', {detail: api.connected}));
    });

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

    api.subscribe('chat.' + meId, 'App\\Events\\MessageSent', function (payload) {
        if (payload.receiver_id !== meId) return;       // my own send or my reaction on their message
        const openWithSender = location.pathname.indexOf('/chat/@') === 0;
        if (! openWithSender) { setChatBadge(payload.receiver_unread); return; }
        // Reading this conversation right now: the page marks it read, so ask for the real count.
        setTimeout(function () {
            fetch(@json(route('chat.unread')), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
                .then(function (r) { return r.json(); }).then(function (d) { setChatBadge(d.count); }).catch(function () {});
        }, 1800);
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
