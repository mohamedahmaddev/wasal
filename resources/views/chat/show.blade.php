@extends('layouts.app', ['title' => $partner->name.' - '.__('الرسائل')])

@section('content')
<div class="glass flex flex-col overflow-hidden" style="height: 72vh; position: relative;">
    <div class="p-4 flex items-center gap-3" style="border-bottom:1px solid var(--line)">
        <a href="{{ route('chat.index') }}" class="ib md:hidden" style="width:36px;height:36px"><x-icon name="x" :size="16"/></a>
        <a href="{{ route('profile.show', $partner) }}" class="flex items-center gap-3">
            <img src="{{ $partner->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <span class="font-bold">{{ $partner->name }}</span>
        </a>
    </div>

    <div id="messages" class="flex-1 overflow-y-auto p-4 space-y-3">@include('partials.messages', ['messages' => $messages, 'me' => auth()->user()])</div>

    <button id="jump" type="button" class="ib grad hidden" style="position:absolute; inset-inline-end:16px; bottom:88px; width:36px; height:36px; color:var(--onacc); z-index:5" title="{{ __('أحدث الرسائل') }}"><x-icon name="down" :size="18"/></button>

    <div id="voice-preview" class="hidden p-3 flex items-center gap-2" style="border-top:1px solid var(--line)">
        <audio id="voice-audio" controls style="height:36px;max-width:220px"></audio>
        <button id="voice-cancel" type="button" class="ib" title="{{ __('امسح') }}"><x-icon name="x" :size="18"/></button>
        <button id="voice-send" type="button" class="ib grad" style="color:var(--onacc)" title="{{ __('ابعت') }}"><x-icon name="send" :size="18"/></button>
    </div>

    <form id="send-form" method="POST" action="{{ route('chat.store', $partner) }}" enctype="multipart/form-data" class="p-3 flex gap-2 items-center" style="border-top:1px solid var(--line)">
        @csrf
        <button id="mic-btn" type="button" class="ib" style="display:none" title="{{ __('تسجيل صوتي') }}"><x-icon name="mic" :size="20"/></button>
        <label class="ib cursor-pointer" title="{{ __('صورة') }}"><x-icon name="image" :size="20"/>
            <input id="send-image" type="file" name="image" accept="image/*" class="hidden">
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
    const meId = @json(auth()->id());

    let lastId = 0;                  // set from the markup once the page is parsed
    let timer = null;
    let socketConnected = false;
    let delay = 5000;                 // first fallback poll after 5s
    const ACTIVE = 5000;              // while a socket is down and the tab is visible
    const IDLE_MAX = 60000;           // backoff ceiling when nothing arrives
    const SAFETY = 60000;             // slow safety poll while the socket is healthy

    function newestId() {
        const nodes = box.querySelectorAll('[data-msg-id]');
        return nodes.length ? parseInt(nodes[nodes.length - 1].dataset.msgId, 10) : 0;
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

    // A message can arrive twice: your own send and a poll that was already in
    // flight both bring it back. Adding by id means the page shows it once.
    function append(html, force) {
        const stick = force || pinned;
        const rows = document.createElement('div');
        rows.innerHTML = html;

        let added = false;
        rows.querySelectorAll('[data-msg-id]').forEach(function (node) {
            if (box.querySelector('[data-msg-id="' + node.dataset.msgId + '"]')) return;
            box.appendChild(node);
            added = true;
        });

        if (! added) return;

        if (stick) scrollDown(true);
        else jump.classList.remove('hidden');   // a new message waits below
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
            const res = await fetch(url + (lastId ? '?after=' + lastId : ''), {
                headers: {'X-Requested-With': 'XMLHttpRequest'},
            });

            if (res.status === 204) {
                // Nothing new: back off up to the ceiling.
                delay = Math.min(Math.round(delay * 1.7), IDLE_MAX);
            } else if (res.ok) {
                append(await res.text());
                lastId = newestId();
                delay = socketConnected ? SAFETY : ACTIVE;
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

    // Sending: post in the background and drop the message into the list, so the
    // page never reloads and the scroll position stays where it was.
    const form = document.getElementById('send-form');
    const input = form.querySelector('[name=body]');
    const file = form.querySelector('[name=image]');
    const button = document.getElementById('send-btn');
    const icoSend = document.getElementById('ico-send');
    const icoLike = document.getElementById('ico-like');
    const LIKE_TITLE = @json(__('إعجاب'));
    const SEND_TITLE = @json(__('ابعت'));
    let sending = false;

    // An empty box sends a thumbs-up, like Messenger: the button swaps between
    // the two as soon as there is something to send.
    function isLike() {
        return ! input.value.trim() && ! file.files.length;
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

    async function submitMessage(data) {
        if (sending) return;               // one send at a time: double taps are ignored

        sending = true;
        button.disabled = true;

        try {
            const res = await fetch(form.action, {
                method: 'POST',
                body: data,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            });

            if (res.ok) {
                const payload = await res.json();
                append(payload.html, true);     // sending always follows your own message
                lastId = Math.max(lastId, parseInt(payload.id, 10) || 0);
                input.value = '';               // the box empties itself after sending
                file.value = '';
                if (voiceBlob === null) resetVoice();
            } else if (res.status !== 422) {
                // Anything unexpected falls back to a normal submit: the message
                // must never disappear silently.
                form.submit();
                return;
            }
        } catch (e) {
            form.submit();
            return;
        } finally {
            sending = false;
            button.disabled = false;
            syncButton();
        }

        input.focus();                      // ready for the next message
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        const data = new FormData(form);
        if (isLike()) data.set('kind', 'like');
        submitMessage(data);
    });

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
            recorder = new MediaRecorder(stream);
            recorder.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
            recorder.onstop = function () {
                stream.getTracks().forEach(function (t) { t.stop(); });
                voiceBlob = new Blob(chunks, {type: recorder.mimeType || 'audio/webm'});
                voiceAudio.src = URL.createObjectURL(voiceBlob);
                preview.classList.remove('hidden');
                mic.classList.remove('rec');
            };
            recorder.start();
            mic.classList.add('rec');
        } catch (e) {
            alert(@json(__('مش قادر أوصل للمايك.')));
        }
    });

    voiceCancel.addEventListener('click', function () {
        if (recorder && recorder.state === 'recording') recorder.stop();
        resetVoice();
    });

    voiceSend.addEventListener('click', function () {
        if (! voiceBlob) return;

        const data = new FormData(form);
        data.set('kind', 'voice');
        data.set('audio', voiceBlob, 'voice.webm');
        resetVoice();
        submitMessage(data);
    });

    // Picking an image submits straight away, through the same background path.
    file.addEventListener('change', function () {
        syncButton();
        if (! file.files.length) return;
        if (form.requestSubmit) form.requestSubmit();
        else form.submit();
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
