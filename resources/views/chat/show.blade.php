@extends('layouts.app', ['title' => $partner->name.' - '.__('الرسائل')])

@section('content')
<div class="glass flex flex-col overflow-hidden" style="height: 72vh;">
    <div class="p-4 flex items-center gap-3" style="border-bottom:1px solid var(--line)">
        <a href="{{ route('chat.index') }}" class="ib md:hidden" style="width:36px;height:36px"><x-icon name="x" :size="16"/></a>
        <a href="{{ route('profile.show', $partner) }}" class="flex items-center gap-3">
            <img src="{{ $partner->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <span class="font-bold">{{ $partner->name }}</span>
        </a>
    </div>

    <div id="messages" class="flex-1 overflow-y-auto p-4 space-y-3">@include('partials.messages', ['messages' => $messages, 'me' => auth()->user()])</div>

    <form method="POST" action="{{ route('chat.store', $partner) }}" enctype="multipart/form-data" class="p-3 flex gap-2 items-center" style="border-top:1px solid var(--line)">
        @csrf
        <label class="ib cursor-pointer" title="{{ __('صورة') }}"><x-icon name="image" :size="20"/>
            <input type="file" name="image" accept="image/*" class="hidden" onchange="this.form.submit()">
        </label>
        <input name="body" autocomplete="off" placeholder="{{ __('اكتب رسالة...') }}" class="flex-1" style="border-radius:999px">
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('ابعت') }}"><x-icon name="send" :size="20"/></button>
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

    // Images arrive after the markup, so the height is still growing when the
    // first scroll runs: scroll again once the new rows have laid out.
    function scrollDown() {
        box.scrollTop = box.scrollHeight;
        setTimeout(function () { box.scrollTop = box.scrollHeight; }, 300);
    }

    function append(html) {
        box.insertAdjacentHTML('beforeend', html);
        scrollDown();
    }

    async function poll() {
        timer = null;
        if (document.hidden) return;   // no traffic while the tab is in the background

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

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wireSocket);
    } else {
        wireSocket();
    }

    poll();                                    // initial load
})();
</script>
@endsection
