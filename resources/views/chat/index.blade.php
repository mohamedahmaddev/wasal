@extends('layouts.app', ['title' => __('الرسائل - وصال')])

@section('content')
<div class="space-y-4">
    <h2 class="text-xl font-bold text-gray-700">{{ __('الرسائل') }}</h2>

    @forelse($conversations as $conversation)
        <a href="{{ route('chat.show', $conversation['partner']) }}" class="flex items-center gap-3 bg-white rounded-2xl shadow p-4 hover:bg-gray-50">
            <img src="{{ $conversation['partner']->avatarUrl() }}" class="w-12 h-12 rounded-full object-cover" alt="">
            <div class="flex-1 min-w-0">
                <div class="font-bold text-gray-800">{{ $conversation['partner']->name }}</div>
                <div class="text-sm text-gray-500 truncate">
                    @if($conversation['last'])
                        {{ $conversation['last']->sender_id === auth()->id() ? __('انت').': ' : '' }}{{ $conversation['last']->body ?: ($conversation['last']->image ? '📷 '.__('صورة') : '') }}
                    @endif
                </div>
            </div>
            @if($conversation['unread'])
                <span class="bg-teal-600 text-white text-xs rounded-full px-2 py-0.5">{{ $conversation['unread'] }}</span>
            @endif
        </a>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">
            {{ __('مفيش محادثات لسه.') }} {{ __('ابدأ محادثة من بروفايل أي حد.') }}
        </div>
    @endforelse
</div>
@endsection
