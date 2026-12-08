@extends('layouts.app', ['title' => $event->title])

@section('content')
<div class="space-y-4">
    <div class="glass overflow-hidden">
        @if($event->cover)
            <img src="{{ $event->coverUrl() }}" class="w-full" style="max-height:320px;object-fit:cover" alt="">
        @endif
        <div class="p-5">
            <div class="flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h1 class="font-bold text-xl" style="word-break:break-word">{{ $event->title }}</h1>
                    <a href="{{ route('profile.show', $event->host) }}" class="text-xs muted flex items-center gap-2 mt-2">
                        <img src="{{ $event->host->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
                        <span>{{ __('منظم المناسبة: :name', ['name' => $event->host->name]) }}</span>
                    </a>
                </div>
                <button type="button" class="ib" style="width:38px;height:38px" title="{{ __('شارك المناسبة') }}"
                        data-share-url="{{ route('events.show', $event) }}" data-share-title="{{ $event->title }}"
                        onclick="var u=this.dataset.shareUrl,t=this.dataset.shareTitle,me=this;if(navigator.share){navigator.share({title:t,url:u}).catch(function(){})}else{navigator.clipboard.writeText(u);me.title='{{ __('اتنسخ اللينك') }}'}"><x-icon name="send" :size="18"/></button>
                @if($event->isHostedBy(auth()->user()))
                    <a href="{{ route('events.edit', $event) }}" class="ib" style="width:38px;height:38px" title="{{ __('عدّل المناسبة') }}" aria-label="{{ __('عدّل المناسبة') }}"><x-icon name="edit" :size="18"/></a>
                    <form method="POST" action="{{ route('events.destroy', $event) }}" data-confirm="{{ __('تمسح المناسبة؟') }}" data-confirm-text="{{ __('هتتشال معاها تسجيلات الناس.') }}">
                        @csrf @method('DELETE')
                        <button class="ib" style="color:#fb7185;width:38px;height:38px" title="{{ __('مسح') }}"><x-icon name="trash" :size="18"/></button>
                    </form>
                @endif
            </div>

            <div class="mt-4 space-y-2 text-sm">
                <div class="flex items-center gap-2"><x-icon name="clock" :size="16"/><span>{{ $event->starts_at->translatedFormat('l j F · g:i A') }}@if($event->ends_at) — {{ $event->ends_at->translatedFormat('g:i A') }}@endif</span>@if($event->startsIn())<span class="text-xs" style="color:var(--acc)">{{ $event->startsIn() }}</span>@endif</div>
                @if($event->place)
                    <div class="flex items-center gap-2"><x-icon name="pin" :size="16"/><span>{{ $event->place }}</span></div>
                @endif
                <div class="flex items-center gap-2 muted"><x-icon name="users" :size="16"/><span>{{ __('جاي: :count', ['count' => $event->going_count]) }} · {{ __('مهتمين: :count', ['count' => $event->interested_count]) }}</span></div>
            </div>

            @if($event->description)
                <p class="mt-4 leading-8" style="white-space:pre-line;word-break:break-word">{{ $event->description }}</p>
            @endif

            @auth
                <div class="mt-5 flex items-center gap-2 flex-wrap">
                    <form method="POST" action="{{ route('events.join', $event) }}">
                        @csrf
                        <input type="hidden" name="status" value="going">
                        <button class="btn {{ $myStatus === 'going' ? '' : 'ab' }}" style="padding:.6rem 1.2rem"><x-icon name="check" :size="17"/>{{ $myStatus === 'going' ? __('إنت جاي ✅') : __('أنا جاي') }}</button>
                    </form>
                    <form method="POST" action="{{ route('events.join', $event) }}">
                        @csrf
                        <input type="hidden" name="status" value="interested">
                        <button class="ab {{ $myStatus === 'interested' ? 'grad' : '' }}" style="{{ $myStatus === 'interested' ? 'color:var(--onacc)' : '' }}"><x-icon name="heart" :size="16"/>{{ __('مهتم') }}</button>
                    </form>
                    @if($myStatus)
                        <form method="POST" action="{{ route('events.leave', $event) }}">
                            @csrf
                            <button class="ab"><x-icon name="x" :size="16"/>{{ __('شيلني') }}</button>
                        </form>
                    @endif
                </div>
            @else
                <div class="mt-5 text-sm muted">{{ __('سجّل دخولك عشان تقول إنك جاي.') }}</div>
            @endauth
        </div>
    </div>

    <div class="glass p-5">
        <h2 class="font-bold mb-3 flex items-center gap-2"><x-icon name="users" :size="18"/>{{ __('اللي جايين') }}</h2>
        @forelse($going as $attendee)
            <a href="{{ route('profile.show', $attendee->user) }}" class="flex items-center gap-3 py-2">
                <img src="{{ $attendee->user->avatarUrl() }}" class="w-9 h-9 rounded-full object-cover" alt="">
                <div class="min-w-0">
                    <div class="text-sm font-semibold truncate">{{ $attendee->user->name }}</div>
                    <div class="text-xs muted" dir="ltr">{{ '@'.$attendee->user->username }}</div>
                </div>
            </a>
        @empty
            <div class="text-sm muted">{{ __('مفيش حد سجل لسه.') }}</div>
        @endforelse
    </div>

    @auth
        @if($invitable->isNotEmpty())
            <div class="glass p-5">
                <h2 class="font-bold mb-3 flex items-center gap-2"><x-icon name="users" :size="18"/>{{ __('ادعي أصحابك') }}</h2>
                @foreach($invitable as $friend)
                    <div class="flex items-center gap-3 py-2">
                        <img src="{{ $friend->avatarUrl() }}" class="w-9 h-9 rounded-full object-cover" alt="">
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-semibold truncate">{{ $friend->name }}</div>
                            <div class="text-xs muted" dir="ltr">{{ '@'.$friend->username }}</div>
                        </div>
                        <form method="POST" action="{{ route('events.invite', $event) }}">
                            @csrf
                            <input type="hidden" name="user_id" value="{{ $friend->id }}">
                            <button class="ab"><x-icon name="plus" :size="15"/>{{ __('ادعي') }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    @endauth
</div>
@endsection
