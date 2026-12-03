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

    <div id="messages" class="flex-1 overflow-y-auto p-4 space-y-3"></div>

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
    const box = document.getElementById('messages');
    const url = @json(route('chat.messages', $partner));

    async function loadMessages() {
        const res = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
        box.innerHTML = await res.text();
        box.scrollTop = box.scrollHeight;
    }

    loadMessages();
    setInterval(loadMessages, 5000);
</script>
@endsection
