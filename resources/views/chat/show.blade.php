@extends('layouts.app', ['title' => $partner->name.' - '.__('الرسائل')])

@section('content')
<div class="bg-white rounded-2xl shadow flex flex-col" style="height: 70vh;">
    <div class="border-b p-4 flex items-center gap-3">
        <a href="{{ route('profile.show', $partner) }}" class="flex items-center gap-3">
            <img src="{{ $partner->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
            <span class="font-bold text-gray-800">{{ $partner->name }}</span>
        </a>
    </div>

    <div id="messages" class="flex-1 overflow-y-auto p-4 space-y-3 bg-gray-50"></div>

    <form method="POST" action="{{ route('chat.store', $partner) }}" enctype="multipart/form-data" class="border-t p-3 flex gap-2 items-center">
        @csrf
        <label class="cursor-pointer text-gray-400 hover:text-teal-600 text-xl" title="{{ __('صورة') }}">
            📎
            <input type="file" name="image" accept="image/*" class="hidden" onchange="this.form.submit()">
        </label>
        <input name="body" autocomplete="off" placeholder="{{ __('اكتب رسالة...') }}" class="flex-1 border rounded-lg px-4 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        <button class="bg-teal-700 text-white rounded-lg px-6 font-bold hover:bg-teal-800">{{ __('ابعت') }}</button>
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
