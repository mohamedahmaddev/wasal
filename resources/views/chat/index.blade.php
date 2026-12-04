@extends('layouts.app', ['title' => __('الرسائل - وصال')])

@section('content')
<div class="space-y-3">
    <h2 class="text-xl font-bold flex items-center gap-2"><x-icon name="chat" :size="22"/>{{ __('الرسائل') }}</h2>

    @forelse($conversations as $conversation)
        <a href="{{ route('chat.show', $conversation['partner']) }}" class="glass glass-hover flex items-center gap-3 p-4">
            <img src="{{ $conversation['partner']->avatarUrl() }}" class="w-12 h-12 rounded-full object-cover" alt="">
            <div class="flex-1 min-w-0">
                <div class="font-bold flex items-center gap-1">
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
            @if($conversation['unread'])<span class="grad rounded-full text-xs font-bold px-2 py-0.5">{{ $conversation['unread'] }}</span>@endif
        </a>
    @empty
        <div class="glass p-8 text-center muted">{{ __('مفيش محادثات لسه.') }} {{ __('ابدأ محادثة من بروفايل أي حد.') }}</div>
    @endforelse
</div>
@endsection
