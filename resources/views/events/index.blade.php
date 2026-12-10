@extends('layouts.app', ['title' => __('المناسبات')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="clock" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('المناسبات') }}</h1>
            <p class="text-xs muted">{{ __('اللي جاي على وصال') }}</p>
        </div>
        <a href="{{ route('events.month') }}" class="glass px-3 py-2 text-xs flex items-center gap-1">
            <x-icon name="clock" :size="14"/>{{ __('التقويم') }}
        </a>
        @auth
            <a href="{{ route('events.create') }}" class="btn" style="padding:.55rem 1.1rem"><x-icon name="plus" :size="16"/>{{ __('اعمل مناسبة') }}</a>
        @endauth
    </div>

    @if($mine->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <span class="ib" style="width:30px;height:30px"><x-icon name="bell" :size="16"/></span>
                <div class="font-bold">{{ __('مناسباتك الجاية') }}</div>
                <span class="text-xs muted">{{ __('هنفكرك قبلها بيوم') }}</span>
            </div>
            <div class="space-y-2">
                @foreach($mine as $event)
                    <a href="{{ route('events.show', $event) }}" class="flex items-center gap-3 p-2 rounded-2xl glass-hover">
                        @if($event->cover)
                            <img src="{{ $event->coverUrl() }}" class="w-12 h-12 rounded-xl object-cover shrink-0" alt="">
                        @else
                            <span class="ib shrink-0" style="width:44px;height:44px"><x-icon name="clock" :size="20"/></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold truncate">{{ $event->title }}</div>
                            <div class="text-xs muted">{{ $event->starts_at->translatedFormat('D j M · g:i A') }}@if($event->startsIn()) · <span style="color:var(--acc)">{{ $event->startsIn() }}</span>@endif</div>
                        </div>
                        <span class="text-xs" style="color:var(--accent)">{{ __('جاي: :count', ['count' => $event->going_count]) }}@if(($event->comments_count ?? 0) > 0) · {{ __('تعليقات: :count', ['count' => $event->comments_count]) }}@endif</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @forelse($events as $event)
        <a href="{{ route('events.show', $event) }}" class="glass glass-hover p-4 block">
            <div class="flex items-start gap-3">
                @if($event->cover)
                    <img src="{{ $event->coverUrl() }}" class="w-20 h-20 rounded-2xl object-cover shrink-0" alt="">
                @else
                    <span class="ib shrink-0" style="width:64px;height:64px"><x-icon name="clock" :size="26"/></span>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="font-bold truncate">{{ $event->title }}</div>
                    <div class="text-xs muted mt-1 flex items-center gap-1"><x-icon name="clock" :size="13"/>{{ $event->starts_at->translatedFormat('D j M · g:i A') }}@if($event->startsIn()) · <span style="color:var(--acc)">{{ $event->startsIn() }}</span>@endif</div>
                    @if($event->place)
                        <div class="text-xs muted mt-1 flex items-center gap-1"><x-icon name="pin" :size="13"/>{{ $event->place }}</div>
                    @endif
                    <div class="text-xs muted mt-1 flex items-center gap-1"><x-icon name="users" :size="13"/>{{ __('جاي: :count', ['count' => $event->going_count]) }} · {{ __('مهتمين: :count', ['count' => $event->interested_count]) }}@if(($event->comments_count ?? 0) > 0) · {{ __('تعليقات: :count', ['count' => $event->comments_count]) }}@endif</div>
                </div>
            </div>
        </a>
    @empty
        @if($mine->isEmpty())
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="clock" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('لسه مفيش مناسبات قدامنا.') }}</div>
            <div class="text-sm muted mb-5">{{ __('أول ما حد يعمل مناسبة هتلاقيها هنا.') }}</div>
            @auth
                <a href="{{ route('events.create') }}" class="btn"><x-icon name="plus" :size="18"/>{{ __('اعمل مناسبة') }}</a>
            @endauth
        </div>
        @endif
    @endforelse

    {{ $events->withQueryString()->links() }}

    @if($past->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <span class="ib" style="width:30px;height:30px"><x-icon name="archive" :size="16"/></span>
                <div class="font-bold">{{ __('مناسبات فاتت') }}</div>
                <span class="text-xs muted">{{ __('اللي خلص خلص') }}</span>
            </div>
            <div class="space-y-2">
                @foreach($past as $event)
                    <a href="{{ route('events.show', $event) }}" class="flex items-center gap-3 p-2 rounded-2xl glass-hover">
                        @if($event->cover)
                            <img src="{{ $event->coverUrl() }}" class="w-12 h-12 rounded-xl object-cover shrink-0" alt="">
                        @else
                            <span class="ib shrink-0" style="width:44px;height:44px"><x-icon name="clock" :size="20"/></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold truncate">{{ $event->title }}</div>
                            <div class="text-xs muted">{{ $event->starts_at->translatedFormat('D j M · g:i A') }}</div>
                        </div>
                        <span class="text-xs" style="color:var(--muted)">{{ __('جاي: :count', ['count' => $event->going_count]) }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
