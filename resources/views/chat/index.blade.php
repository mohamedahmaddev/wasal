@extends('layouts.app', ['title' => __('الرسائل - وصال')])

@section('content')
<div class="space-y-3" id="conv-list">
    <h2 class="text-xl font-bold flex items-center gap-2"><x-icon name="chat" :size="22"/>{{ __('الرسائل') }}</h2>

    <form method="GET" action="{{ route('chat.index') }}" class="glass p-2 flex items-center gap-2">
        <input name="q" value="{{ $q ?? '' }}" autocomplete="off" class="flex-1" style="border-radius:999px" placeholder="{{ __('دوّر على محادثة بالاسم...') }}" aria-label="{{ __('دوّر على محادثة') }}">
        @if(($q ?? '') !== '')
            <a href="{{ route('chat.index') }}" class="ib" style="width:36px;height:36px" title="{{ __('إغلاق') }}"><x-icon name="x" :size="16"/></a>
        @endif
        <button class="ib" style="width:36px;height:36px" title="{{ __('دوّر') }}" aria-label="{{ __('دوّر') }}"><x-icon name="search" :size="16"/></button>
    </form>

    <a href="{{ route('chat.searchAll') }}" class="glass glass-hover flex items-center gap-2 p-3">
        <x-icon name="search" :size="18"/>
        <span class="font-bold">{{ __('دوّر في الرسايل') }}</span>
        <span class="muted text-xs flex-1 truncate">{{ __('كل المحادثات مرة واحدة') }}</span>
        <x-icon name="chev-l" :size="16" class="muted"/>
    </a>

    @forelse($conversations as $conversation)
        <a href="{{ route('chat.show', $conversation['partner']) }}" class="glass glass-hover flex items-center gap-3 p-4">
            <img src="{{ $conversation['partner']->avatarUrl() }}" class="w-12 h-12 rounded-full object-cover" alt="">
            <div class="flex-1 min-w-0">
                <div class="font-bold flex items-center gap-1 {{ $conversation['partner']->nameClass(auth()->user()) }}">
                    {{ $conversation['partner']->name }}
                    @if($conversation['partner']->presenceLabel(auth()->user()) && $conversation['partner']->isOnline())
                        <span title="{{ __('متصل الآن') }}" style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#34d399"></span>
                    @endif
                </div>
                <div class="text-sm muted truncate">
                    @if($conversation['last'])
                        @if($conversation['last']->sender_id === auth()->id())
                            <span class="font-semibold" style="color:var(--acc)">{{ __('انت') }}:</span>
                            <x-icon name="check" :size="14" style="display:inline-block;vertical-align:-2px"/>
                        @endif
                        {{ $conversation['last']->snippet() }}
                    @endif
                </div>
            </div>
            @if(in_array($conversation['partner']->id, $pinnedIds ?? [], true))<x-icon name="pin" :size="14" class="muted" title="{{ __('مثبتة') }}"/>@endif
            @if(in_array($conversation['partner']->id, $mutedIds ?? [], true))<x-icon name="bell" :size="14" class="muted" title="{{ __('مكتومة') }}"/>@endif
            @if($conversation['unread'])<span class="grad rounded-full text-xs font-bold px-2 py-0.5">{{ $conversation['unread'] }}</span>@endif
        </a>
    @empty
        @if(($q ?? '') !== '')
            <div class="glass p-8 text-center muted">{{ __('مفيش محادثة بالاسم ده.') }}</div>
        @elseif(($archivedConversations ?? collect())->isNotEmpty())
            {{-- The list is empty but the conversations are still here, one card below. --}}
            <div class="glass p-6 text-center text-sm muted">{{ __('مفيش محادثات مفتوحة. المؤرشفة تحت.') }}</div>
        @else
            {{-- No conversations yet is not a dead end: the people list is one tap away. --}}
            <div class="glass p-10 text-center">
                <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="chat" :size="26"/></div>
                <div class="font-bold mb-1">{{ __('مفيش محادثات لسه.') }}</div>
                <div class="text-sm muted mb-5">{{ __('اختار حد من الناس وابعتله أول رسالة.') }}</div>
                <a href="{{ route('people') }}" class="btn"><x-icon name="users" :size="18"/>{{ __('شوف الناس') }}</a>
            </div>
        @endif
    @endforelse

    @if(($archivedConversations ?? collect())->isNotEmpty())
        <div class="glass p-4">
            <h2 class="font-bold mb-2 flex items-center gap-2"><x-icon name="archive" :size="18"/>{{ __('المحادثات المؤرشفة') }} ({{ $archivedConversations->count() }})</h2>
            <p class="muted text-xs mb-2">{{ __('مش بتظهر في الليستة، وترجع لوحدها أول ما حد يبعتلك رسالة جديدة.') }}</p>
            @foreach($archivedConversations as $conversation)
                <div class="flex items-center gap-3 py-2">
                    <img src="{{ $conversation['partner']->avatarUrl() }}" class="w-9 h-9 rounded-full object-cover" alt="">
                    <a href="{{ route('chat.show', $conversation['partner']) }}" class="flex-1 truncate">{{ $conversation['partner']->name }}</a>
                    <form method="POST" action="{{ route('chat.unarchive', $conversation['partner']) }}">
                        @csrf
                        <button class="ab">{{ __('رجّعها') }}</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</div>
@push('scripts')
<script>
// Keep the conversation list live: a new message re-fetches the list and swaps it in,
// so the newest conversation jumps to the top with its unread count and last line.
(function () {
    let busy = false, again = false;
    async function refresh() {
        if (busy) { again = true; return; }
        busy = true;
        try {
            const res = await fetch(location.href, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (res.ok) {
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                const fresh = doc.getElementById('conv-list');
                const cur = document.getElementById('conv-list');
                if (fresh && cur) cur.innerHTML = fresh.innerHTML;
            }
        } catch (e) {}
        busy = false;
        if (again) { again = false; refresh(); }
    }
    document.addEventListener('wasal:message', function () { setTimeout(refresh, 300); });
})();
</script>
@endpush
@endsection
