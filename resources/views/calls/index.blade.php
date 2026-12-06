@extends('layouts.app', ['title' => __('المكالمات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="phone" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('المكالمات') }}</h1>
            <p class="text-xs muted">{{ __('كل مكالمة صوتية أو فيديو، داخلة أو خارجة') }}</p>
        </div>
    </div>

    <div class="glass p-2 flex items-center gap-2">
        <a href="{{ route('calls.index') }}" class="ab" style="{{ $filter === 'all' ? 'background:var(--acc);color:#fff' : '' }}">{{ __('الكل') }}</a>
        <a href="{{ route('calls.index', ['filter' => 'missed']) }}" class="ab" style="{{ $filter === 'missed' ? 'background:var(--acc);color:#fff' : '' }}">{{ __('فايتة') }}</a>
    </div>

    @forelse($calls as $call)
        @php
            $mine = $call->caller_id === auth()->id();
            $other = $mine ? $call->callee : $call->caller;
            $video = $call->kind === 'video';
            $seconds = ($call->answered_at && $call->ended_at) ? max(0, $call->answered_at->diffInSeconds($call->ended_at)) : null;
            $dur = $seconds === null ? null : sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
            $label = match ($call->status) {
                'missed' => $mine ? __('محدش رد') : __('مكالمة فايتة'),
                'declined' => $mine ? __('اترفضت') : __('انت رفضتها'),
                'ended' => $dur ? ($video ? __('مكالمة فيديو') : __('مكالمة صوتية')).' · '.$dur : __('مكالمة خلصت'),
                'ringing', 'accepted' => __('شغالة دلوقتي'),
                default => $call->status,
            };
            $bad = in_array($call->status, ['missed', 'declined'], true);
        @endphp
        <div class="glass glass-hover p-3 flex items-center gap-3">
            <a href="{{ route('profile.show', $other) }}" class="shrink-0">
                <img src="{{ $other->avatarUrl() }}" alt="" class="w-11 h-11 rounded-full object-cover">
            </a>
            <div class="flex-1 min-w-0">
                <a href="{{ route('profile.show', $other) }}" class="font-bold block truncate" style="color:var(--text)">{{ $other->name ?: $other->username }}</a>
                <div class="text-xs {{ $bad ? '' : 'muted' }} flex items-center gap-1" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;{{ $bad ? 'color:#fb7185' : '' }}">
                    <x-icon :name="$mine ? 'send' : 'reply'" :size="13"/>
                    <span>{{ $label }}</span>
                    <span class="muted">· {{ $call->created_at->diffForHumans(short: true) }}</span>
                </div>
            </div>
            <button type="button" class="ab" data-call="audio" data-call-to="{{ $other->username }}" title="{{ __('مكالمة صوتية') }}" aria-label="{{ __('مكالمة صوتية') }}"><x-icon name="phone" :size="17"/></button>
            <button type="button" class="ab" data-call="video" data-call-to="{{ $other->username }}" title="{{ __('مكالمة فيديو') }}" aria-label="{{ __('مكالمة فيديو') }}"><x-icon name="video" :size="17"/></button>
        </div>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="phone" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش مكالمات لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ __('من صفحة أي حد أو من الشات، دوس على أيقونة التليفون وابدأ مكالمة صوتية أو فيديو.') }}</div>
            <a href="{{ route('feed') }}" class="btn"><x-icon name="home" :size="18"/>{{ __('رجوع للرئيسية') }}</a>
        </div>
    @endforelse

    {{ $calls->links() }}
</div>
@endsection
