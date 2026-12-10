@extends('layouts.app', ['title' => __('دوّر في الرسايل').' - '.__('وصال')])

@section('content')
{{-- The words that were typed stand out inside a long message. --}}
<style>mark{background:rgba(255,209,102,.32);color:inherit;border-radius:4px;padding:0 2px}</style>
<div class="space-y-3">
    <div class="flex items-center gap-2">
        <a href="{{ route('chat.index') }}" class="ib" style="width:36px;height:36px" title="{{ __('رجوع') }}" aria-label="{{ __('رجوع') }}"><x-icon name="chev-r" :size="16"/></a>
        <h2 class="text-xl font-bold flex items-center gap-2"><x-icon name="search" :size="22"/>{{ __('دوّر في الرسايل') }}</h2>
    </div>

    <form method="GET" action="{{ route('chat.searchAll') }}" class="glass p-2 flex items-center gap-2">
        <input name="q" value="{{ $q }}" autocomplete="off" class="flex-1" style="border-radius:999px" placeholder="{{ __('دوّر في رسايل كل المحادثات...') }}" aria-label="{{ __('دوّر في الرسايل') }}">
        @if($q !== '')
            <a href="{{ route('chat.searchAll') }}" class="ib" style="width:36px;height:36px" title="{{ __('إغلاق') }}"><x-icon name="x" :size="16"/></a>
        @endif
        <button class="ib" style="width:36px;height:36px" title="{{ __('دوّر') }}" aria-label="{{ __('دوّر') }}"><x-icon name="search" :size="16"/></button>
    </form>

    @if($q === '')
        <div class="glass p-8 text-center muted">{{ __('دوّر على كلمة في كل محادثاتك، والنتايج هتظهر هنا.') }}</div>
    @elseif(mb_strlen($q) < 2)
        <div class="glass p-8 text-center muted">{{ __('اكتب حرفين على الأقل عشان ندوّر.') }}</div>
    @elseif($groups->isEmpty())
        <div class="glass p-8 text-center muted">{{ __('مفيش رسايل فيها الكلمة دي.') }}</div>
    @else
        <p class="muted text-sm">{{ $total === 1 ? __('رسالة واحدة فيها «:q»', ['q' => $q]) : __(':n رسايل فيها «:q»', ['n' => $total, 'q' => $q]) }}</p>

        @foreach($groups as $group)
            <div class="glass p-4">
                <div class="flex items-center gap-2 mb-3">
                    <img src="{{ $group['partner']->avatarUrl() }}" class="w-9 h-9 rounded-full object-cover" alt="">
                    <a href="{{ route('chat.show', $group['partner']) }}" class="font-bold flex-1 truncate">{{ $group['partner']->name }}</a>
                    <span class="muted text-xs">{{ $group['messages']->count() }}</span>
                    <a href="{{ route('chat.show', $group['partner']) }}" class="ib" style="width:32px;height:32px" title="{{ __('افتح المحادثة') }}"><x-icon name="chat" :size="16"/></a>
                </div>
                @foreach($group['messages'] as $message)
                    <a href="{{ route('chat.show', $group['partner']) }}" class="glass glass-hover block p-3 mb-2" style="border-radius:12px">
                        <div class="text-sm" style="white-space:pre-wrap;word-break:break-word">{!! $highlight((string) $message->body) !!}</div>
                        <div class="muted text-xs mt-1">@if($message->sender_id === auth()->id()){{ __('انت') }} · @endif{{ $message->created_at?->diffForHumans() }}</div>
                    </a>
                @endforeach
            </div>
        @endforeach
    @endif
</div>
@endsection
