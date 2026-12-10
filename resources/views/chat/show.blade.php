@extends('layouts.app', ['title' => $partner->name.' - '.__('الرسائل')])

@section('content')
<div class="glass flex flex-col overflow-hidden chat-panel" style="position: relative;">
    <div class="p-4 flex items-center gap-3" style="border-bottom:1px solid var(--line)">
        <a href="{{ route('chat.index') }}" class="ib md:hidden" style="width:36px;height:36px"><x-icon name="x" :size="16"/></a>
        <a href="{{ route('profile.show', $partner) }}" class="flex items-center gap-3">
            <img src="{{ $partner->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <span class="font-bold">{{ $partner->name }}</span>
            @php($presence = $partner->presenceLabel(auth()->user()))
            @if($presence)
                <span class="text-xs" id="presence" style="color:{{ $partner->isOnline() ? '#34d399' : 'var(--muted)' }}">{{ $presence }}</span>
            @endif
            <span class="text-xs hidden" id="typing" style="color:var(--acc)">{{ __('بيكتب...') }}</span>
            <span class="text-xs hidden" id="recording" style="color:var(--acc)">{{ __('بيسجل ريكورد الآن...') }}</span>
        </a>
        {{-- Calls and search stay on the bar; the rest of the chat's actions
             live behind one menu, so the partner's name keeps its room on a
             phone. --}}
        <div class="flex items-center gap-1 ms-auto">
            <button type="button" class="ib" data-call="audio" data-call-to="{{ $partner->username }}" title="{{ __('مكالمة صوتية') }}" aria-label="{{ __('مكالمة صوتية') }}"><x-icon name="phone" :size="20"/></button>
            <button type="button" class="ib" id="search-btn" title="{{ __('دوّر في المحادثة') }}" aria-label="{{ __('دوّر في المحادثة') }}"><x-icon name="search" :size="20"/></button>
            <details class="chat-more" id="chat-more">
                <summary class="ib" style="width:36px;height:36px" title="{{ __('المزيد') }}" aria-label="{{ __('المزيد') }}"><x-icon name="more" :size="20"/></summary>
                <div class="glass cmenu">
                    <button type="button" data-call="video" data-call-to="{{ $partner->username }}"><x-icon name="video" :size="18"/><span>{{ __('مكالمة فيديو') }}</span></button>
                    <a href="{{ route('chat.media', $partner) }}"><x-icon name="image" :size="18"/><span>{{ __('وسائط المحادثة') }}</span></a>
                    <button type="button" class="{{ \App\Models\ChatPin::has(auth()->user(), $partner) ? 'on' : '' }}" id="pin-btn" data-pinned="{{ \App\Models\ChatPin::has(auth()->user(), $partner) ? '1' : '0' }}" data-url="{{ route('chat.pin', $partner) }}" title="{{ __('تثبيت المحادثة') }}" aria-label="{{ __('تثبيت المحادثة') }}">
                        <x-icon name="pin" :size="18"/><span data-label>{{ \App\Models\ChatPin::has(auth()->user(), $partner) ? __('إلغاء التثبيت') : __('تثبيت المحادثة') }}</span>
                    </button>
                    <button type="button" class="{{ \App\Models\ChatMute::has(auth()->user(), $partner) ? 'on' : '' }}" id="mute-btn" data-muted="{{ \App\Models\ChatMute::has(auth()->user(), $partner) ? '1' : '0' }}" data-url="{{ route('chat.mute', $partner) }}" title="{{ __('كتم المحادثة') }}" aria-label="{{ __('كتم المحادثة') }}">
                        <x-icon name="bell" :size="18"/><span data-label>{{ \App\Models\ChatMute::has(auth()->user(), $partner) ? __('إلغاء الكتم') : __('كتم المحادثة') }}</span>
                    </button>
                    <button type="button" id="archive-btn" data-url="{{ route('chat.archive', $partner) }}" title="{{ __('أرشفة المحادثة') }}" aria-label="{{ __('أرشفة المحادثة') }}"><x-icon name="archive" :size="18"/><span>{{ __('أرشفة المحادثة') }}</span></button>
                </div>
            </details>
        </div>
    </div>

    <div id="search-panel" class="hidden p-3" style="border-bottom:1px solid var(--line)">
        <div class="flex items-center gap-2">
            <input id="search-input" autocomplete="off" class="flex-1" style="border-radius:999px" placeholder="{{ __('دوّر في المحادثة...') }}" aria-label="{{ __('دوّر في المحادثة') }}">
            <button id="search-close" type="button" class="ib" style="width:36px;height:36px" title="{{ __('إغلاق') }}"><x-icon name="x" :size="16"/></button>
        </div>
        <div id="search-results" class="mt-2 space-y-1" style="max-height:38vh;overflow-y:auto"></div>
    </div>

    <div id="sel-bar">
        <button id="sel-cancel" type="button" class="ib" title="{{ __('إلغاء') }}"><x-icon name="x" :size="18"/></button>
        <span id="sel-count" class="font-bold flex-1"></span>
        <button id="sel-delete" type="button" class="ib" style="color:#fb7185" title="{{ __('مسح') }}"><x-icon name="trash" :size="20"/></button>
    </div>

    <div id="messages" class="flex-1 overflow-y-auto p-4 space-y-3">
        @if($messages->isEmpty())
            {{-- An empty thread is an invitation, not a dead end. --}}
            <div class="h-full flex flex-col items-center justify-center text-center gap-3" id="first-message">
                <img src="{{ $partner->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover" alt="">
                <div>
                    <div class="font-bold">{{ __('لسه مفيش رسايل بينكم') }}</div>
                    <div class="text-sm muted">{{ __('ابدأ بسؤال بسيط، أو دوس على واحدة من دي:') }}</div>
                </div>
                <div class="flex flex-wrap gap-2 justify-center">
                    @foreach([__('إزيك؟ 👋'), __('شفت البوست بتاعك وعجبني'), __('عامل إيه النهاردة؟')] as $opener)
                        <button type="button" class="ab opener" data-text="{{ $opener }}">{{ $opener }}</button>
                    @endforeach
                </div>
            </div>
        @else
            @include('partials.messages', ['messages' => $messages, 'me' => auth()->user()])
        @endif
    </div>
    <script>
    // An opener drops into the box; sending stays his call.
    document.addEventListener('click', function (e) {
        var chip = e.target.closest && e.target.closest('.opener');
        if (!chip) return;
        var box = document.querySelector('input[name="body"]');
        if (!box) return;
        box.value = chip.dataset.text || '';
        box.dispatchEvent(new Event('input', { bubbles: true }));
        box.focus();
    });
    // The invitation goes away the moment the first message lands.
    (function () {
        var box = document.getElementById('messages');
        var empty = document.getElementById('first-message');
        if (!box || !empty) return;
        new MutationObserver(function () {
            if (box.children.length > 1) empty.remove();
        }).observe(box, { childList: true });
    })();
    </script>

    <button id="jump" type="button" class="ib grad hidden" style="position:absolute; inset-inline-end:16px; bottom:88px; width:36px; height:36px; color:var(--onacc); z-index:5" title="{{ __('أحدث الرسائل') }}"><x-icon name="down" :size="18"/></button>

    <div id="voice-preview" class="hidden p-3 flex items-center gap-2" style="border-top:1px solid var(--line)">
        <audio id="voice-audio" controls style="height:36px;max-width:220px"></audio>
        <button id="voice-cancel" type="button" class="ib" title="{{ __('امسح') }}"><x-icon name="x" :size="18"/></button>
        <button id="voice-send" type="button" class="ib grad" style="color:var(--onacc)" title="{{ __('ابعت') }}"><x-icon name="send" :size="18"/></button>
    </div>

    <div id="reply-bar">
        <div class="reply-quote"><b id="reply-name"></b><span id="reply-text"></span></div>
        <button id="reply-cancel" type="button" class="ib" style="width:36px;height:36px" title="{{ __('إلغاء') }}"><x-icon name="x" :size="16"/></button>
    </div>

    <div id="img-tray" class="hidden p-3 flex gap-3 overflow-x-auto" style="border-top:1px solid var(--line)"></div>

    <form id="send-form" method="POST" action="{{ route('chat.store', $partner) }}" enctype="multipart/form-data" class="p-3 flex gap-2 items-center" style="border-top:1px solid var(--line)">
        @csrf
        <button id="mic-btn" type="button" class="ib" style="display:none" title="{{ __('تسجيل صوتي') }}"><x-icon name="mic" :size="20"/></button>
        <label class="ib cursor-pointer" title="{{ __('صورة') }}"><x-icon name="image" :size="20"/>
            <input id="send-image" type="file" accept="image/*" multiple class="hidden">
        </label>
        <input name="body" autocomplete="off" placeholder="{{ __('اكتب رسالة...') }}" class="flex-1" style="border-radius:999px">
        <button id="send-btn" type="submit" class="ib grad" style="color:var(--onacc)" title="{{ __('ابعت') }}" aria-label="{{ __('ابعت') }}">
            <span id="ico-send"><x-icon name="send" :size="20"/></span>
            <span id="ico-like" class="hidden"><x-icon name="thumb" :size="20"/></span>
        </button>
    </form>
</div>

<script>
(function () {
    const box = document.getElementById('messages');
    const url = @json(route('chat.messages', $partner));
    window.wasalChatPartner = @json($partner->username);   // lets the call-log lines offer a redial
    const meId = @json(auth()->id());

    let lastId = 0;                  // set from the markup once the page is parsed
    let timer = null;
    let socketConnected = false;
    let delay = 5000;                 // first fallback poll after 5s
    const ACTIVE = 5000;              // while a socket is down and the tab is visible
    const IDLE_MAX = 60000;           // backoff ceiling when nothing arrives
    const SAFETY = 60000;             // slow safety poll while the socket is healthy

    // Pending bubbles (sent, not yet confirmed) live at the very end and are
    // never counted as the newest server message.
    function confirmed() { return box.querySelectorAll('[data-msg-id]:not([data-pending])'); }

    function maxRev() {
        let max = 0;
        confirmed().forEach(function (n) { max = Math.max(max, parseInt(n.dataset.rev, 10) || 0); });
        return max;
    }

    function newestId() {
        let max = 0;
        confirmed().forEach(function (n) { max = Math.max(max, parseInt(n.dataset.msgId, 10) || 0); });
        return max;
    }

    // Server ids are the order of truth. A confirmed bubble goes before the
    // first confirmed bubble with a bigger id, and always before pending ones.
    function insertSorted(node) {
        const id = parseInt(node.dataset.msgId, 10);
        let before = null;
        for (const n of box.children) {
            if (n.dataset.pending) { before = n; break; }
            if (n.dataset.msgId && parseInt(n.dataset.msgId, 10) > id) { before = n; break; }
        }
        box.insertBefore(node, before);
    }

    // The conversation ships with the page, so the poller only has to ask for
    // what came after it.
    lastId = newestId();

    // Scroll: the view opens on the newest message and stays pinned there, but
    // never yanks someone who scrolled up to read older ones.
    const jump = document.getElementById('jump');
    let pinned = true;                // the view is sitting on the newest message
    const NEAR = 80;                  // px from the bottom still counts as "at the bottom"

    function atBottom() {
        return box.scrollHeight - box.scrollTop - box.clientHeight < NEAR;
    }

    box.addEventListener('scroll', function () {
        pinned = atBottom();
        jump.classList.toggle('hidden', pinned);
    });

    // Images arrive after the markup, so the height keeps growing after the
    // first scroll: pin again on each layout tick while the view is still pinned.
    function scrollDown(force) {
        if (! force && ! pinned) return;
        pinned = true;
        jump.classList.add('hidden');
        box.scrollTop = box.scrollHeight;
        const pin = function () { if (pinned) box.scrollTop = box.scrollHeight; };
        requestAnimationFrame(pin);
        setTimeout(pin, 120);
        setTimeout(pin, 400);
        setTimeout(pin, 900);
    }

    // A message can arrive twice: the reply to your own send and a poll that was
    // already in flight both bring it back. The client id matches it to the
    // pending bubble, the server id keeps it from showing twice.
    function append(html, force) {
        const stick = force || pinned;
        const rows = document.createElement('div');
        rows.innerHTML = html;

        let added = false;
        let incoming = false;
        rows.querySelectorAll('[data-msg-id]').forEach(function (node) {
            const old = box.querySelector('[data-msg-id="' + node.dataset.msgId + '"]:not([data-pending])');
            if (old) {
                if (node.dataset.clientId) dropPending(node.dataset.clientId);
                // Same message again: swap it only when it really changed
                // (a reaction, a delete, a read receipt), and never while a
                // local change to it is still on its way to the server.
                if (old.dataset.busy) return;
                if ((parseInt(node.dataset.rev, 10) || 0) <= (parseInt(old.dataset.rev, 10) || 0)) return;
                if (old.classList.contains('sel')) node.classList.add('sel');
                old.replaceWith(node);
                return;
            }
            const cid = node.dataset.clientId;
            const pending = cid ? box.querySelector('[data-pending][data-client-id="' + cid + '"]') : null;
            if (pending) pending.remove();
            insertSorted(node);
            added = true;
            if (node.dataset.mine === '0') incoming = true;
        });

        if (! added) return false;

        if (incoming && window.wasalMessagePing) window.wasalMessagePing();   // a sound for their message, never for your own

        if (stick) scrollDown(true);
        else jump.classList.remove('hidden');   // a new message waits below
        return true;
    }

    function dropPending(cid) {
        const p = box.querySelector('[data-pending][data-client-id="' + cid + '"]');
        if (p) p.remove();
    }

    jump.addEventListener('click', function () { scrollDown(true); });

    box.querySelectorAll('img').forEach(function (img) {
        if (! img.complete) img.addEventListener('load', function () { scrollDown(); });
    });

    scrollDown(true);                                   // open on the newest message
    window.addEventListener('load', function () { scrollDown(); });

    let polling = false;

    async function poll() {
        timer = null;
        if (document.hidden) return;   // no traffic while the tab is in the background
        if (polling) { schedule(); return; }   // one request at a time

        polling = true;

        try {
            const res = await fetch(url + (lastId ? '?after=' + lastId + '&since=' + maxRev() : ''), {
                headers: {'X-Requested-With': 'XMLHttpRequest'},
            });

            if (res.status === 204) {
                // Nothing new: back off up to the ceiling.
                delay = Math.min(Math.round(delay * 1.7), IDLE_MAX);
            } else if (res.ok) {
                const grew = append(await res.text());
                lastId = newestId();
                delay = socketConnected ? SAFETY : (grew ? ACTIVE : Math.min(Math.round(delay * 1.7), IDLE_MAX));
            }
        } catch (e) {
            delay = Math.min(delay * 2, IDLE_MAX);   // network trouble: slow down, keep trying
        } finally {
            polling = false;
        }

        schedule();
    }

    function schedule() {
        if (timer || document.hidden) return;
        timer = setTimeout(poll, delay);
    }

    // Socket: instant delivery. The event only triggers a fetch, so the server
    // keeps owning the markup and the polling path stays identical. The shared
    // connection lives in partials/realtime.blade.php, which loads after this.
    function wireSocket() {
        const api = window.wasal;
        if (! api || ! api.subscribe) return;      // no socket: polling carries the page

        socketConnected = api.connected;
        document.addEventListener('wasal:socket', function (e) {
            socketConnected = e.detail;
            delay = socketConnected ? SAFETY : ACTIVE;
            if (socketConnected) poll();           // catch up on whatever was missed
        });

        api.subscribe('chat.' + meId, 'App\\Events\\MessageSent', function () {
            if (timer) { clearTimeout(timer); timer = null; }
            delay = 1000;                          // react right away, then normal cadence
            poll();
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            if (timer) { clearTimeout(timer); timer = null; }
        } else {
            delay = socketConnected ? SAFETY : ACTIVE;
            poll();                                // catch up the moment the tab is back
        }
    });

    // Sending is optimistic: the bubble appears the moment you press send, in a
    // pending state. A queue posts them one at a time so the server ids come out
    // in the order you sent; each post carries a client id, so a retry or a poll
    // that returns the message first never makes a duplicate.
    const form = document.getElementById('send-form');
    const input = form.querySelector('[name=body]');
    const file = document.getElementById('send-image');
    const tray = document.getElementById('img-tray');
    const button = document.getElementById('send-btn');
    const icoSend = document.getElementById('ico-send');
    const icoLike = document.getElementById('ico-like');
    const csrf = form.querySelector('[name=_token]').value;
    const LIKE_TITLE = @json(__('إعجاب'));
    const SEND_TITLE = @json(__('ابعت'));
    const CAPTION = @json(__('اكتب تعليق...'));
    const REMOVE = @json(__('شيل'));
    const RETRY = @json(__('جرّب تاني'));
    const FAILED = @json(__('ما اتبعتتش'));
    let trayItems = [];               // images picked but not sent yet
    const queue = [];
    let running = false;
    let seq = 0;

    // An empty box sends a thumbs-up, like Messenger: the button swaps between
    // the two as soon as there is something to send.
    function isLike() {
        return ! input.value.trim() && ! trayItems.length;
    }

    function syncButton() {
        const like = isLike();
        icoSend.classList.toggle('hidden', like);
        icoLike.classList.toggle('hidden', ! like);
        button.title = like ? LIKE_TITLE : SEND_TITLE;
        button.setAttribute('aria-label', button.title);
    }

    input.addEventListener('input', syncButton);
    syncButton();

    // Tapping send must not steal focus: a like should not raise the keyboard,
    // and a typed message keeps it up.
    button.addEventListener('mousedown', function (e) { e.preventDefault(); });

    function newClientId() {
        seq += 1;
        return 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8) + seq;
    }

    function el(tag, cls, text) {
        const n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text) n.textContent = text;
        return n;
    }

    function pendingNode(item) {
        const row = el('div', 'msg-row flex justify-end');
        row.dataset.msgId = '999999999999';
        row.dataset.pending = '1';
        row.dataset.clientId = item.clientId;
        const bubble = el('div', 'bubble me');
        bubble.style.opacity = '.65';
        if (item.reply) bubble.appendChild(quoteEl(item.reply));
        if (item.image) {
            const img = el('img', 'rounded-2xl max-w-full mb-1');
            img.src = URL.createObjectURL(item.image);
            bubble.appendChild(img);
        }
        if (item.kind === 'voice' && item.audio) {
            const au = el('audio');
            au.controls = true;
            au.src = URL.createObjectURL(item.audio);
            au.style.cssText = 'max-width:220px;height:36px';
            bubble.appendChild(au);
        } else if (item.kind === 'like') {
            const l = el('div', '', '👍');
            l.style.cssText = 'font-size:26px;line-height:1.1';
            bubble.appendChild(l);
        } else if (item.body) {
            bubble.appendChild(el('div', 'whitespace-pre-line', item.body));
        }
        const meta = el('div', 'text-[10px] mt-1 opacity-70 flex items-center gap-1', '🕓');
        meta.dir = 'ltr';
        meta.className += ' pending-meta';
        bubble.appendChild(meta);
        row.appendChild(bubble);
        item.node = row;
        return row;
    }

    function markFailed(item, reason) {
        const meta = item.node.querySelector('.pending-meta');
        item.node.firstChild.style.opacity = '1';
        item.node.firstChild.style.outline = '1px solid #f87171';
        meta.textContent = '';
        meta.appendChild(el('span', '', '⚠ ' + FAILED + (reason ? ' — ' + reason : '')));
        const retry = el('button', '', '↻');
        retry.type = 'button';
        retry.title = RETRY;
        retry.style.cssText = 'font-size:16px;padding:0 6px;min-width:32px;min-height:28px';
        retry.addEventListener('click', function () {
            item.node.firstChild.style.outline = '';
            item.node.firstChild.style.opacity = '.65';
            meta.textContent = '🕓';
            enqueue(item, true);
        });
        meta.appendChild(retry);
        const drop = el('button', '', '✕');
        drop.type = 'button';
        drop.title = REMOVE;
        drop.style.cssText = 'font-size:14px;padding:0 6px;min-width:32px;min-height:28px';
        drop.addEventListener('click', function () { item.node.remove(); });
        meta.appendChild(drop);
    }

    function buildData(item) {
        const d = new FormData();
        d.set('_token', csrf);
        d.set('client_id', item.clientId);
        if (item.kind === 'like') d.set('kind', 'like');
        if (item.kind === 'voice') { d.set('kind', 'voice'); d.set('audio', item.audio, item.name || 'voice.webm'); }
        if (item.body) d.set('body', item.body);
        if (item.reply) d.set('reply_to_id', item.reply.id);
        if (item.image) d.set('image', item.image);
        return d;
    }

    async function run() {
        if (running) return;
        running = true;
        while (queue.length) {
            const item = queue.shift();
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: buildData(item),
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                });
                if (! res.ok) {
                    const err = await res.json().catch(() => ({}));
                    throw new Error(err.message || ('http ' + res.status));
                }
                const payload = await res.json();
                append(payload.html, true);          // swaps the pending bubble for the real one
                dropPending(item.clientId);
                lastId = Math.max(lastId, newestId());
            } catch (e) {
                markFailed(item, e && e.message);
            }
        }
        running = false;
    }

    function enqueue(item, retry) {
        if (! retry) {
            if (replyTo && item.kind !== 'like') { item.reply = replyTo; clearReply(); }
            box.appendChild(pendingNode(item));
            scrollDown(true);
        }
        queue.push(item);
        run();
    }

    // Image tray: preview every picked image with its own caption before sending.
    function renderTray() {
        tray.textContent = '';
        tray.classList.toggle('hidden', ! trayItems.length);
        trayItems.forEach(function (t, i) {
            const card = el('div', 'flex flex-col gap-1 shrink-0');
            card.style.width = '120px';
            const wrap = el('div', '');
            wrap.style.cssText = 'position:relative;width:120px;height:120px';
            const img = el('img', 'rounded-2xl');
            img.src = t.url;
            img.style.cssText = 'width:120px;height:120px;object-fit:cover';
            const x = el('button', 'ib', '✕');
            x.type = 'button';
            x.title = REMOVE;
            x.style.cssText = 'position:absolute;top:4px;inset-inline-end:4px;width:28px;height:28px;font-size:13px;background:rgba(0,0,0,.6);color:#fff';
            x.addEventListener('click', function () {
                URL.revokeObjectURL(t.url);
                trayItems.splice(i, 1);
                renderTray();
                syncButton();
            });
            wrap.appendChild(img);
            wrap.appendChild(x);
            const cap = el('input', '');
            cap.placeholder = CAPTION;
            cap.value = t.caption;
            cap.maxLength = 2000;
            cap.style.cssText = 'width:120px;font-size:13px;padding:.35rem .6rem;border-radius:12px';
            cap.addEventListener('input', function () { t.caption = cap.value; });
            card.appendChild(wrap);
            card.appendChild(cap);
            tray.appendChild(card);
        });
    }

    file.addEventListener('change', function () {
        Array.from(file.files).slice(0, 10 - trayItems.length).forEach(function (f) {
            trayItems.push({file: f, url: URL.createObjectURL(f), caption: ''});
        });
        file.value = '';
        renderTray();
        syncButton();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        const text = input.value.trim();

        if (trayItems.length) {
            // One image: the message box doubles as its caption.
            if (trayItems.length === 1 && ! trayItems[0].caption.trim() && text) {
                trayItems[0].caption = text;
            }
            const usedText = trayItems.length === 1 && trayItems[0].caption.trim() === text;

            trayItems.forEach(function (t) {
                enqueue({clientId: newClientId(), kind: 'text', body: t.caption.trim() || null, image: t.file});
                URL.revokeObjectURL(t.url);
            });
            trayItems = [];
            renderTray();

            if (text && ! usedText) enqueue({clientId: newClientId(), kind: 'text', body: text});
        } else if (text) {
            enqueue({clientId: newClientId(), kind: 'text', body: text});
        } else {
            enqueue({clientId: newClientId(), kind: 'like'});   // a like never touches the input
            input.value = '';
            syncButton();
            return;
        }

        input.value = '';
        syncButton();
        input.focus();                        // typing flow: keyboard stays up
    });

    // ---- Reply, reactions, delete and multi-select ----
    const PARTNER = @json($partner->name);
    const reactUrl = function (id) { return @json(url('chat/@'.$partner->username.'/messages')) + '/' + id + '/react'; };
    const deleteUrl = @json(route('chat.delete', $partner));
    const forwardTargetsUrl = @json(route('chat.forward-targets'));
    const editUrl = function (id) { return @json(url('chat/@'.$partner->username.'/messages')) + '/' + id; };
    const T = {
        you: @json(__('انت')), reply: @json(__('رد')), del: @json(__('مسح')), cancel: @json(__('إلغاء')),
        delOne: @json(__('تمسح الرسالة؟')), delMany: @json(__('تمسح الرسايل دي؟')),
        forMe: @json(__('مسح عندي بس')), forAll: @json(__('مسح عند الكل')),
        forMeNote: @json(__('الطرف التاني هيفضل شايفها.')), forAllNote: @json(__('هتختفي عند الاتنين وهتبان "رسالة اتمسحت".')),
        edit: @json(__('تعديل')), save: @json(__('حفظ')), failedEdit: @json(__('التعديل ما تمش، جرّب تاني.')), picked: @json(__('محدد')), deletedMsg: @json(__('رسالة اتمسحت')),
        failedReact: @json(__('معرفتش أبعت الرياكشن.')), failedDel: @json(__('المسح ما تمش، جرّب تاني.')),
        forward: @json(__('تحويل')), forwardedTo: @json(__('اتبعتت لـ :name')), noTargets: @json(__('مفيش محادثات تانية تحوّلها.')),
        loading: @json(__('بيتحمّل…')),
        failedForward: @json(__('التحويل ما تمش، جرّب تاني.')),
    };
    const QUICK = ['👍', '❤️', '😂', '😮', '😢', '🙏'];
    const EMOJI = [
        ['😀', '😀 😃 😄 😁 😆 😅 😂 🤣 🥲 ☺️ 😊 😇 🙂 🙃 😉 😌 😍 🥰 😘 😗 😙 😚 😋 😛 😝 😜 🤪 🤨 🧐 🤓 😎 🥸 🤩 🥳 😏 😒 😞 😔 😟 😕 🙁 ☹️ 😣 😖 😫 😩 🥺 😢 😭 😤 😠 😡 🤬 🤯 😳 🥵 🥶 😱 😨 😰 😥 😓 🤗 🤔 🫡 🤭 🫢 🤫 🤥 😶 😐 😑 😬 🙄 😯 😦 😧 😮 😲 🥱 😴 🤤 😪 😵 🤐 🥴 🤢 🤮 🤧 😷 🤒 🤕 🤑 🤠 😈 👿 👹 👺 🤡 💩 👻 💀 ☠️ 👽 🤖 🎃'],
        ['👋', '👋 🤚 🖐️ ✋ 🖖 👌 🤌 🤏 ✌️ 🤞 🫰 🤟 🤘 🤙 👈 👉 👆 👇 ☝️ 👍 👎 ✊ 👊 🤛 🤜 👏 🙌 🫶 👐 🤲 🤝 🙏 ✍️ 💅 🤳 💪 🦾 👀 👁️ 👅 👄 🧠 🫀 🫁 🦷 🦴 👶 🧒 👦 👧 🧑 👨 👩 🧔 👴 👵 🙍 🙎 🙅 🙆 💁 🙋 🧏 🙇 🤦 🤷'],
        ['❤️', '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 💔 ❤️‍🔥 ❤️‍🩹 ❣️ 💕 💞 💓 💗 💖 💘 💝 💟 ☮️ ✝️ ☪️ 🕉️ ✡️ 🔯 ♈ ♉ ♊ ♋ ♌ ♍ ♎ ♏ ♐ ♑ ♒ ♓ ⭐ 🌟 ✨ ⚡ 🔥 💥 🌈 ☀️ 🌙 ☁️ ❄️ ☔ 💧 🌊'],
        ['🐶', '🐶 🐱 🐭 🐹 🐰 🦊 🐻 🐼 🐨 🐯 🦁 🐮 🐷 🐸 🐵 🙈 🙉 🙊 🐔 🐧 🐦 🐤 🦆 🦅 🦉 🦇 🐺 🐗 🐴 🦄 🐝 🪱 🐛 🦋 🐌 🐞 🐜 🕷️ 🐢 🐍 🦎 🐙 🦑 🦐 🦀 🐡 🐠 🐟 🐬 🐳 🐋 🦈 🐊 🐅 🐆 🦓 🐘 🦒 🐪 🌵 🌴 🌳 🌲 🌹 🌸 🌼 🌻 🍀 🍁'],
        ['🍔', '🍏 🍎 🍐 🍊 🍋 🍌 🍉 🍇 🍓 🫐 🍒 🍑 🥭 🍍 🥥 🥝 🍅 🥑 🥦 🥕 🌽 🌶️ 🥔 🍞 🥐 🧀 🍗 🍖 🌭 🍔 🍟 🍕 🌮 🌯 🥙 🍳 🥘 🍲 🍜 🍝 🍣 🍤 🍙 🍚 🍦 🍩 🍪 🎂 🍰 🍫 🍬 🍭 🍯 ☕ 🍵 🥤 🧃 🍺 🍷 🥂'],
        ['⚽', '⚽ 🏀 🏈 ⚾ 🎾 🏐 🏉 🎱 🏓 🥊 🎯 🎮 🎲 🧩 🎨 🎬 🎤 🎧 🎸 🎹 🥁 🚗 🚕 🚌 🏎️ 🚓 🚑 🚒 ✈️ 🚀 🛸 🚲 🏍️ ⛵ 🚢 🏠 🏢 🏫 🕌 ⛪ 🕋 🌍 🌙 ⌚ 📱 💻 ⌨️ 🖥️ 📷 🔋 💡 📚 ✏️ 📌 🔑 🔒 🎁 🎉 🎊 🏆 🥇 💰 💎 ⏰'],
        ['✅', '✅ ❌ ❎ ❓ ❗ ‼️ ⁉️ ⚠️ 🚫 ⭕ 💯 🔴 🟠 🟡 🟢 🔵 🟣 ⚫ ⚪ ➕ ➖ ➗ ✔️ ➡️ ⬅️ ⬆️ ⬇️ 🔄 🔔 🔕 💬 💭 🗨️ 👁️‍🗨️ 🆗 🆕 🆒 🔝 🔜 ©️ ®️ ™️'],
    ].map(function (c) { return {icon: c[0], list: c[1].split(' ').filter(Boolean)}; });

    let replyTo = null;
    const replyBar = document.getElementById('reply-bar');

    function setReply(row) {
        const mine = row.dataset.mine === '1';
        const bubble = row.querySelector('[data-bubble]');
        const text = snippetOf(row);
        replyTo = {id: row.dataset.msgId, name: mine ? T.you : PARTNER, text: text};
        document.getElementById('reply-name').textContent = replyTo.name;
        document.getElementById('reply-text').textContent = text;
        replyBar.classList.add('on');
        input.focus();
    }

    function clearReply() {
        replyTo = null;
        replyBar.classList.remove('on');
    }

    document.getElementById('reply-cancel').addEventListener('click', clearReply);

    function snippetOf(row) {
        const b = row.querySelector('[data-bubble]');
        if (! b) return '';
        const body = b.querySelector('.whitespace-pre-line');
        if (body) return body.textContent.replace(/\s+/g, ' ').trim().slice(0, 80);
        if (b.querySelector('audio')) return '🎤';
        if (b.querySelector('img:not(.rx-chip img)')) return '📷';
        return '👍';
    }

    function quoteEl(reply) {
        const a = el('div', 'reply-quote');
        a.appendChild(el('b', '', reply.name));
        a.appendChild(el('span', '', reply.text));
        return a;
    }

    function goTo(id) {
        const row = box.querySelector('[data-msg-id="' + id + '"]:not([data-pending])');
        if (! row) return;
        row.scrollIntoView({block: 'center', behavior: 'smooth'});
        row.classList.remove('flash-hl');
        void row.offsetWidth;
        row.classList.add('flash-hl');
        setTimeout(function () { row.classList.remove('flash-hl'); }, 1300);
    }

    // ---- Reactions: change the chips at once, then confirm with the server.
    function localReact(row, emoji) {
        let rx = row.querySelector('[data-rx-row]');
        if (! rx) {
            rx = el('div', 'rx-row');
            rx.dataset.rxRow = '1';
            row.querySelector('[data-bubble]').appendChild(rx);
        }
        const mineChip = rx.querySelector('.rx-chip.mine');
        const prev = mineChip ? mineChip.dataset.rx : null;
        function bump(chip, delta) {
            let n = parseInt((chip.querySelector('i') || {}).textContent, 10) || 1;
            n += delta;
            let badge = chip.querySelector('i');
            if (n <= 0) { chip.remove(); return; }
            if (n === 1) { if (badge) badge.remove(); return; }
            if (! badge) { badge = document.createElement('i'); chip.appendChild(badge); }
            badge.textContent = n;
        }
        if (mineChip) { mineChip.classList.remove('mine'); bump(mineChip, -1); }
        if (prev !== emoji) {
            let chip = rx.querySelector('.rx-chip[data-rx="' + emoji + '"]');
            if (chip) { bump(chip, 1); } else {
                chip = el('button', 'rx-chip', emoji);
                chip.type = 'button';
                chip.dataset.rx = emoji;
                rx.appendChild(chip);
            }
            chip.classList.add('mine');
        }
        if (! rx.children.length) rx.remove();
    }

    async function react(row, emoji) {
        if (row.dataset.pending || row.dataset.deleted) return;
        const snapshot = row.cloneNode(true);
        row.dataset.busy = '1';
        localReact(row, emoji);
        try {
            const d = new FormData();
            d.set('_token', csrf);
            d.set('emoji', emoji);
            const res = await fetch(reactUrl(row.dataset.msgId), {
                method: 'POST', body: d,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            });
            if (! res.ok) throw new Error('http ' + res.status);
            const payload = await res.json();
            const tmp = document.createElement('div');
            tmp.innerHTML = payload.html;
            const fresh = tmp.firstElementChild;
            if (row.classList.contains('sel')) fresh.classList.add('sel');
            row.replaceWith(fresh);
        } catch (e) {
            delete snapshot.dataset.busy;
            row.replaceWith(snapshot);
            window.wasalDialog({title: T.failedReact, actions: [{label: 'OK', value: true, kind: 'primary'}]});
        }
    }

    function openEmojiPicker(done) {
        window.wasalDialog({
            sheet: true,
            actions: [{label: T.cancel, value: null}],
            build: function (sheet, close) {
                const tabs = el('div', 'emo-tabs');
                const grid = el('div', 'emo-grid');
                function show(i) {
                    tabs.querySelectorAll('button').forEach(function (b, j) { b.classList.toggle('on', i === j); });
                    grid.textContent = '';
                    EMOJI[i].list.forEach(function (e) {
                        const b = el('button', '', e);
                        b.type = 'button';
                        b.addEventListener('click', function () { close(e); done(e); });
                        grid.appendChild(b);
                    });
                }
                EMOJI.forEach(function (c, i) {
                    const b = el('button', '', c.icon);
                    b.type = 'button';
                    b.addEventListener('click', function () { show(i); });
                    tabs.appendChild(b);
                });
                sheet.appendChild(tabs);
                sheet.appendChild(grid);
                show(0);
            },
        });
    }

    // Tap a message: reactions on top, then reply and delete.
    function openActions(row) {
        const deleted = !! row.dataset.deleted;
        const mineChip = row.querySelector('.rx-chip.mine');
        const mineEmoji = mineChip ? mineChip.dataset.rx : null;
        window.wasalDialog({
            sheet: true,
            actions: [],
            build: function (sheet, close) {
                if (! deleted) {
                    const rowEl = el('div', 'rx-pick');
                    QUICK.forEach(function (e) {
                        const b = el('button', mineEmoji === e ? 'mine' : '', e);
                        b.type = 'button';
                        b.addEventListener('click', function () { close(null); react(row, e); });
                        rowEl.appendChild(b);
                    });
                    const more = el('button', '', '+');
                    more.type = 'button';
                    more.style.cssText = 'font-size:26px;font-weight:700';
                    more.addEventListener('click', function () { close(null); openEmojiPicker(function (e) { react(row, e); }); });
                    rowEl.appendChild(more);
                    sheet.appendChild(rowEl);
                }
                const acts = el('div', 'wd-actions');
                if (! deleted) {
                    const r = el('button', 'wd-btn', '↩ ' + T.reply);
                    r.type = 'button';
                    r.addEventListener('click', function () { close(null); setReply(row); });
                    acts.appendChild(r);
                }
                // Text or a photo can be passed on, mine or theirs.
                if (! deleted && (row.querySelector('.whitespace-pre-line') || row.querySelector('img[data-lightbox]'))) {
                    const fw = el('button', 'wd-btn', '↪ ' + T.forward);
                    fw.type = 'button';
                    fw.addEventListener('click', function () { close(null); openForward(row); });
                    acts.appendChild(fw);
                }
                if (row.dataset.mine === '1' && ! deleted && row.querySelector('.whitespace-pre-line') && ! row.querySelector('audio')) {
                    const ed = el('button', 'wd-btn', '✏️ ' + T.edit);
                    ed.type = 'button';
                    ed.addEventListener('click', function () { close(null); startEdit(row); });
                    acts.appendChild(ed);
                }
                const d = el('button', 'wd-btn danger', '🗑 ' + T.del);
                d.type = 'button';
                d.addEventListener('click', function () { close(null); askDelete([row]); });
                acts.appendChild(d);
                sheet.appendChild(acts);
            },
        });
    }

    // ---- Forward a text message into another conversation: pick the person,
    // then the server copies the text and keeps the link to the original.
    //
    // The list is fetched once while the page is idle, not on the tap: this page
    // keeps polling, and on a busy server a request made at tap time can sit
    // behind those for many seconds, so the sheet looked dead. Now it opens at
    // once from what is already here, and shows a loading row only if it has to
    // wait.
    let forwardTargets = null;
    let forwardFetch = null;

    function loadForwardTargets() {
        if (forwardTargets) return Promise.resolve(forwardTargets);
        if (forwardFetch) return forwardFetch;
        forwardFetch = fetch(forwardTargetsUrl, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.ok ? r.json() : {targets: []}; })
            .then(function (j) { forwardTargets = (j && j.targets) || []; forwardFetch = null; return forwardTargets; })
            .catch(function () { forwardFetch = null; return []; });
        return forwardFetch;
    }

    setTimeout(loadForwardTargets, 2000);

    function openForward(row) {
        window.wasalDialog({
            sheet: true,
            title: T.forward,
            actions: [],
            build: function (sheet, close) {
                const list = el('div', '');
                list.style.cssText = 'max-height:52vh;overflow:auto';
                sheet.appendChild(list);

                const render = function (targets) {
                    list.innerHTML = '';
                    if (! targets.length) {
                        list.appendChild(el('div', 'wd-text', T.noTargets));
                        return;
                    }
                    targets.forEach(function (t) {
                        const b = el('button', 'wd-btn', t.name || t.username);
                        b.type = 'button';
                        b.style.cssText = 'display:flex;gap:10px;align-items:center;width:100%';
                        if (t.avatar) {
                            const im = document.createElement('img');
                            im.src = t.avatar; im.alt = '';
                            im.style.cssText = 'width:34px;height:34px;border-radius:50%;object-fit:cover';
                            b.appendChild(im);
                        }
                        b.addEventListener('click', function () { close(null); sendForward(t, row); });
                        list.appendChild(b);
                    });
                };

                if (forwardTargets) { render(forwardTargets); return; }
                list.appendChild(el('div', 'wd-text', T.loading));
                loadForwardTargets().then(render);
            },
        });
    }

    async function sendForward(target, row) {
        try {
            const d = new FormData();
            d.set('_token', csrf);
            d.set('forward_of', row.dataset.msgId);
            const res = await fetch(target.url, {method: 'POST', body: d, headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
            if (! res.ok) throw new Error('http ' + res.status);
            window.wasalDialog({title: T.forwardedTo.replace(':name', target.name || target.username), actions: [{label: 'OK', value: true, kind: 'primary'}]});
        } catch (e) {
            window.wasalDialog({title: T.failedForward, actions: [{label: 'OK', value: true, kind: 'primary'}]});
        }
    }

    // ---- Edit my own text message in place.
    function startEdit(row) {
        const textEl = row.querySelector('.whitespace-pre-line');
        if (! textEl || row.dataset.busy) return;
        const original = textEl.textContent;
        const wrap = el('div', 'msg-edit');
        const ta = document.createElement('textarea');
        ta.value = original; ta.rows = 2; ta.maxLength = 2000;
        ta.style.cssText = 'width:100%;min-width:200px;background:rgba(255,255,255,.12);color:inherit;border-radius:12px;padding:8px;border:1px solid var(--line);resize:vertical';
        const bar = el('div', '');
        bar.style.cssText = 'display:flex;gap:6px;justify-content:flex-end;margin-top:6px';
        const cancel = el('button', 'btn btn-soft', T.cancel); cancel.type = 'button';
        const save = el('button', 'btn', T.save); save.type = 'button';
        bar.appendChild(cancel); bar.appendChild(save);
        wrap.appendChild(ta); wrap.appendChild(bar);
        textEl.replaceWith(wrap);
        ta.focus();
        const back = function () { wrap.replaceWith(textEl); };
        cancel.addEventListener('click', back);
        save.addEventListener('click', async function () {
            const val = ta.value.trim();
            if (! val || val === original) { back(); return; }
            row.dataset.busy = '1'; save.disabled = true;
            try {
                const d = new FormData();
                d.set('_token', csrf); d.set('_method', 'PUT'); d.set('body', val);
                const res = await fetch(editUrl(row.dataset.msgId), {method: 'POST', body: d, headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
                if (! res.ok) throw new Error('http ' + res.status);
                const payload = await res.json();
                const tmp = document.createElement('div');
                tmp.innerHTML = payload.html;
                row.replaceWith(tmp.firstElementChild);
            } catch (e) {
                delete row.dataset.busy; save.disabled = false;
                window.wasalDialog({title: T.failedEdit, actions: [{label: 'OK', value: true, kind: 'primary'}]});
            }
        });
    }

    // ---- Delete: always asks, and offers "for me" or "for everyone".
    async function askDelete(rows) {
        const canAll = rows.every(function (r) { return r.dataset.mine === '1' && ! r.dataset.deleted; });
        const actions = [{label: T.forMe, value: 'me', kind: canAll ? '' : 'danger'}];
        if (canAll) actions.push({label: T.forAll, value: 'all', kind: 'danger'});
        actions.push({label: T.cancel, value: null});
        const scope = await window.wasalDialog({
            title: rows.length > 1 ? T.delMany : T.delOne,
            text: canAll ? T.forMe + ': ' + T.forMeNote + '\n' + T.forAll + ': ' + T.forAllNote : T.forMe + ': ' + T.forMeNote,
            actions: actions,
        });
        if (! scope) return;
        exitSelect();
        doDelete(rows, scope);
    }

    async function doDelete(rows, scope) {
        const ids = rows.map(function (r) { return r.dataset.msgId; });
        const saved = rows.map(function (r) { return {node: r, next: r.nextSibling}; });
        rows.forEach(function (r) {
            r.dataset.busy = '1';
            if (scope === 'me') r.style.display = 'none'; else r.style.opacity = '.45';
        });
        function restore() {
            saved.forEach(function (s) { s.node.style.display = ''; s.node.style.opacity = ''; delete s.node.dataset.busy; });
            window.wasalDialog({title: T.failedDel, actions: [{label: 'OK', value: true, kind: 'primary'}]});
        }
        try {
            const d = new FormData();
            d.set('_token', csrf);
            d.set('scope', scope);
            ids.forEach(function (id) { d.append('ids[]', id); });
            const res = await fetch(deleteUrl, {
                method: 'POST', body: d,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            });
            if (! res.ok) throw new Error('http ' + res.status);
            const payload = await res.json();
            rows.forEach(function (r) {
                const html = payload.html && payload.html[r.dataset.msgId];
                if (scope === 'all' && html) {
                    const tmp = document.createElement('div');
                    tmp.innerHTML = html;
                    r.replaceWith(tmp.firstElementChild);
                } else if (scope === 'me') {
                    r.remove();
                } else {
                    r.style.opacity = '';
                    delete r.dataset.busy;
                }
            });
        } catch (e) {
            restore();
        }
    }

    // ---- Selection mode (long press) ----
    const selBar = document.getElementById('sel-bar');
    const selCount = document.getElementById('sel-count');
    const card = box.parentElement;
    let selecting = false;

    function selected() { return Array.from(box.querySelectorAll('.msg-row.sel')); }

    function syncSel() {
        const n = selected().length;
        selCount.textContent = n + ' ' + T.picked;
        if (! n) exitSelect();
    }

    function enterSelect(row) {
        selecting = true;
        card.classList.add('sel-mode');
        row.classList.add('sel');
        syncSel();
    }

    function exitSelect() {
        selecting = false;
        card.classList.remove('sel-mode');
        box.querySelectorAll('.msg-row.sel').forEach(function (r) { r.classList.remove('sel'); });
    }

    document.getElementById('sel-cancel').addEventListener('click', exitSelect);
    document.getElementById('sel-delete').addEventListener('click', function () {
        const rows = selected();
        if (rows.length) askDelete(rows);
    });

    let pressTimer = null;
    let pressStart = null;
    let suppressClick = false;

    box.addEventListener('pointerdown', function (e) {
        const row = e.target.closest('.msg-row');
        if (! row || row.dataset.pending || e.target.closest('audio, a, .rx-chip, .msg-edit')) return;
        pressStart = {x: e.clientX, y: e.clientY};
        pressTimer = setTimeout(function () {
            pressTimer = null;
            suppressClick = true;
            if (navigator.vibrate) navigator.vibrate(15);
            if (! selecting) enterSelect(row); else { row.classList.toggle('sel'); syncSel(); }
        }, 450);
    });

    function cancelPress() { if (pressTimer) { clearTimeout(pressTimer); pressTimer = null; } }
    box.addEventListener('pointermove', function (e) {
        if (pressTimer && pressStart && Math.hypot(e.clientX - pressStart.x, e.clientY - pressStart.y) > 10) cancelPress();
    });
    ['pointerup', 'pointercancel', 'pointerleave', 'scroll'].forEach(function (ev) { box.addEventListener(ev, cancelPress); });
    box.addEventListener('contextmenu', function (e) { if (e.target.closest('.msg-row')) e.preventDefault(); });

    box.addEventListener('click', function (e) {
        if (suppressClick) { suppressClick = false; e.preventDefault(); e.stopPropagation(); return; }

        if (e.target.closest('.msg-edit')) return; // typing in or saving the inline editor
        if (e.target.closest('[data-call]')) return; // call controls handle their own tap

        const quote = e.target.closest('[data-goto]');
        if (quote) { e.preventDefault(); goTo(quote.dataset.goto); return; }

        const row = e.target.closest('.msg-row');
        if (! row || row.dataset.pending) return;

        const chip = e.target.closest('.rx-chip');
        if (chip && ! selecting) { react(row, chip.dataset.rx); return; }

        if (selecting) {
            e.preventDefault();
            e.stopPropagation();
            row.classList.toggle('sel');
            syncSel();
            return;
        }

        if (e.target.closest('audio, [data-lightbox], a')) return;
        if (row.dataset.busy) return;
        openActions(row);
    }, true);

    // Voice notes: record, listen back, then send. The browser only shows the
    // microphone when it can actually record.
    const mic = document.getElementById('mic-btn');
    const preview = document.getElementById('voice-preview');
    const voiceAudio = document.getElementById('voice-audio');
    const voiceSend = document.getElementById('voice-send');
    const voiceCancel = document.getElementById('voice-cancel');
    let recorder = null;
    let chunks = [];
    let voiceBlob = null;

    if (mic && window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
        mic.style.display = '';
    }

    // Android Chrome records webm, iOS Safari mp4/m4a, Firefox ogg: ask for the
    // first one this browser says it can produce instead of guessing.
    function voiceOptions() {
        const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/mp4;codecs=mp4a.40.2', 'audio/ogg;codecs=opus', 'audio/ogg'];
        if (! window.MediaRecorder || ! MediaRecorder.isTypeSupported) return {};
        for (const type of candidates) {
            if (MediaRecorder.isTypeSupported(type)) return {mimeType: type};
        }
        return {};
    }

    function voiceName() {
        const type = (recorder && recorder.mimeType) || (voiceBlob && voiceBlob.type) || 'audio/webm';
        if (type.indexOf('mp4') > -1) return 'voice.m4a';
        if (type.indexOf('ogg') > -1) return 'voice.ogg';
        if (type.indexOf('mpeg') > -1) return 'voice.mp3';
        return 'voice.webm';
    }

    function resetVoice() {
        voiceBlob = null;
        chunks = [];
        voiceAudio.removeAttribute('src');
        preview.classList.add('hidden');
        mic.classList.remove('rec');
    }

    mic.addEventListener('click', async function () {
        if (recorder && recorder.state === 'recording') {
            recorder.stop();
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({audio: true});
            chunks = [];
            recorder = new MediaRecorder(stream, voiceOptions());
            recorder.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
            recorder.onstop = function () {
                stream.getTracks().forEach(function (t) { t.stop(); });
                voiceBlob = new Blob(chunks, {type: recorder.mimeType || 'audio/webm'});
                voiceAudio.src = URL.createObjectURL(voiceBlob);
                preview.classList.remove('hidden');
                mic.classList.remove('rec');
                if (window.wasalRecording) window.wasalRecording(false);
            };
            recorder.start();
            mic.classList.add('rec');
            if (window.wasalRecording) window.wasalRecording(true);
        } catch (e) {
            const name = (e && e.name) || '';
            alert(name === 'NotAllowedError' || name === 'SecurityError'
                ? @json(__('المتصفح رافض إذن المايك. افتح إعدادات الموقع في المتصفح واسمح بالميكروفون وجرّب تاني.'))
                : (name === 'NotFoundError' ? @json(__('مفيش مايك متاح على الجهاز ده.')) : @json(__('مش قادر أوصل للمايك.'))));
        }
    });

    voiceCancel.addEventListener('click', function () {
        if (recorder && recorder.state === 'recording') recorder.stop();
        resetVoice();
    });

    voiceSend.addEventListener('click', function () {
        if (! voiceBlob) return;

        const blob = voiceBlob;
        resetVoice();
        enqueue({clientId: newClientId(), kind: 'voice', audio: blob, name: voiceName()});
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wireSocket);
    } else {
        wireSocket();
    }

    schedule();                                // first check after the initial delay
})();
</script>
@endsection

@push('scripts')
@once
<script>
// "Typing" is a whisper on a channel only the two sides may join, so it costs
// no request and no database row. If the socket is down nothing happens.
function startTyping() {
    const ME = @json(auth()->id());
    const THEM = @json($partner->id);
    const api = window.wasal;
    const box = document.getElementById('typing');
    const presence = document.getElementById('presence');
    if (! ME || ! THEM || ! box || ! api || ! api.channel) return;

    // The channel name matches the pattern in routes/channels.php: two ids.
    const chan = api.channel('conversation.' + Math.min(ME, THEM) + '.' + Math.max(ME, THEM));
    if (! chan) return;

    let hideTimer = null;
    chan.bind('client-typing', function () {
        if (box.classList.contains('hidden') && window.wasalTypingTick) window.wasalTypingTick();
        box.classList.remove('hidden');
        if (presence) presence.classList.add('hidden');
        clearTimeout(hideTimer);
        hideTimer = setTimeout(function () {
            box.classList.add('hidden');
            if (presence) presence.classList.remove('hidden');
        }, 3500);
    });

    const recBox = document.getElementById('recording');
    let recTimer = null;
    chan.bind('client-recording', function (payload) {
        if (! recBox) return;
        const on = ! payload || payload.on !== false;
        recBox.classList.toggle('hidden', ! on);
        if (presence) presence.classList.toggle('hidden', on);
        clearTimeout(recTimer);
        if (on) recTimer = setTimeout(function () { recBox.classList.add('hidden'); if (presence) presence.classList.remove('hidden'); }, 90000);
    });

    // The recorder announces itself on the same channel.
    window.wasalRecording = function (on) {
        try { chan.trigger('client-recording', {on: !! on}); } catch (e) {}
    };

    const input = document.querySelector('input[name=body]');
    if (! input) return;

    let last = 0;
    input.addEventListener('input', function () {
        if (input.value.trim() === '') return;
        const now = Date.now();
        if (now - last < 2500) return;      // one whisper every 2.5s is enough
        last = now;
        try { chan.trigger('client-typing', {id: ME}); } catch (e) {}
    });
}

// The socket partial is included after the page body, so wait for it.
if (window.wasal) startTyping();
else document.addEventListener('DOMContentLoaded', startTyping);
</script>
@endonce


@endpush

{{-- Searching inside one conversation: the box on top asks the server for the
     messages that match, and tapping a result jumps to it in the thread. --}}
@push('scripts')
<script>
(function () {
    // One menu for the chat's quieter actions: it closes the moment one is used,
    // so the next tap lands on the thread and not on the menu.
    const more = document.getElementById('chat-more');
    if (more) {
        more.addEventListener('click', function (e) {
            if (e.target.closest('a, button')) more.removeAttribute('open');
        });
        document.addEventListener('click', function (e) {
            if (more.open && ! more.contains(e.target)) more.removeAttribute('open');
        });
    }

    const archiveBtn = document.getElementById('archive-btn');
    if (archiveBtn) {
        const csrf = document.querySelector('input[name=_token]').value;
        archiveBtn.addEventListener('click', function () {
            fetch(archiveBtn.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}
            }).then(function (r) {
                if (r.ok) location.href = '{{ route('chat.index') }}';
            });
        });
    }

    const mute = document.getElementById('mute-btn');
    if (mute) {
        const token = document.querySelector('input[name=_token]').value;
        mute.addEventListener('click', function () {
            const on = mute.dataset.muted === '1';
            fetch(mute.dataset.url, {
                method: on ? 'DELETE' : 'PUT',
                credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': token}
            }).then(function (r) {
                if (!r.ok) return;
                mute.dataset.muted = on ? '0' : '1';
                mute.classList.toggle('grad', !on);
                mute.classList.toggle('on', !on);
                const label = mute.querySelector('[data-label]');
                if (label) label.textContent = on ? @json(__('كتم المحادثة')) : @json(__('إلغاء الكتم'));
            });
        });
    }
})();
(function () {
    const pin = document.getElementById('pin-btn');
    if (pin) {
        const token = document.querySelector('input[name=_token]').value;
        pin.addEventListener('click', function () {
            const on = pin.dataset.pinned === '1';
            fetch(pin.dataset.url, {
                method: on ? 'DELETE' : 'PUT',
                credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': token}
            }).then(function (r) {
                if (!r.ok) return;
                pin.dataset.pinned = on ? '0' : '1';
                pin.classList.toggle('grad', !on);
                pin.classList.toggle('on', !on);
                const label = pin.querySelector('[data-label]');
                if (label) label.textContent = on ? @json(__('تثبيت المحادثة')) : @json(__('إلغاء التثبيت'));
            });
        });
    }
})();
(function () {
    const btn = document.getElementById('search-btn');
    const panel = document.getElementById('search-panel');
    const input = document.getElementById('search-input');
    const results = document.getElementById('search-results');
    const close = document.getElementById('search-close');
    if (!btn || !panel || !input || !results) return;

    const URL = @json(route('chat.search', $partner));
    const T = {
        empty: @json(__('مفيش رسايل فيها الكلمة دي.')),
        short: @json(__('اكتب حرفين على الأقل.')),
        older: @json(__('الرسالة دي أقدم من اللي محمّل على الشاشة دلوقتي.')),
        failed: @json(__('البحث اتعطل، جرب تاني.')),
        you: @json(__('أنت')),
    };

    let timer = null;
    let seq = 0;

    function note(text) {
        results.innerHTML = '';
        const div = document.createElement('div');
        div.className = 'text-xs muted';
        div.style.padding = '6px 4px';
        div.textContent = text;
        results.appendChild(div);
    }

    function render(rows) {
        results.innerHTML = '';
        rows.forEach(function (row) {
            const hit = document.createElement('button');
            hit.type = 'button';
            hit.dataset.hit = row.id;
            hit.style.cssText = 'display:flex;flex-direction:column;gap:2px;width:100%;text-align:start;padding:8px 10px;border-radius:12px;background:var(--soft)';

            const body = document.createElement('span');
            body.className = 'text-sm';
            body.style.wordBreak = 'break-word';
            body.textContent = row.body;

            const meta = document.createElement('span');
            meta.className = 'text-[10px] muted';
            meta.textContent = (row.mine ? T.you + ' · ' : '') + (row.at || '');

            hit.appendChild(body);
            hit.appendChild(meta);
            results.appendChild(hit);
        });
    }

    input.addEventListener('input', function () {
        const q = input.value.trim();
        clearTimeout(timer);
        if (q.length < 2) {
            if (q) note(T.short); else results.innerHTML = '';
            return;
        }
        const mine = ++seq;
        timer = setTimeout(function () {
            fetch(URL + '?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (mine !== seq) return;             // a newer keystroke won
                    const rows = data.results || [];
                    if (!rows.length) note(T.empty); else render(rows);
                })
                .catch(function () { if (mine === seq) note(T.failed); });
        }, 300);
    });

    results.addEventListener('click', function (e) {
        const hit = e.target.closest('[data-hit]');
        if (!hit) return;
        const row = document.querySelector('[data-msg-id="' + hit.dataset.hit + '"]');
        if (!row) { note(T.older); return; }

        row.scrollIntoView({behavior: 'smooth', block: 'center'});
        const before = row.style.boxShadow;
        row.style.boxShadow = '0 0 0 2px var(--ga)';
        setTimeout(function () { row.style.boxShadow = before; }, 1600);

        toggle(false);
    });

    function toggle(show) {
        panel.classList.toggle('hidden', !show);
        if (show) { input.focus(); } else { input.value = ''; results.innerHTML = ''; }
    }

    btn.addEventListener('click', function () { toggle(panel.classList.contains('hidden')); });
    close.addEventListener('click', function () { toggle(false); });
})();
</script>
@endpush
