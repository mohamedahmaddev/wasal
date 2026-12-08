@extends('layouts.app', ['title' => __('مين زار بروفايلك')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="users" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('مين زار بروفايلك') }}</h1>
            <p class="text-xs muted">{{ $profileUser->name }} · {{ $visits->count() }}</p>
        </div>
        <a href="{{ route('profile.show', $profileUser) }}" class="ab">{{ __('البروفايل') }}</a>
    </div>

    @forelse($visits as $visit)
        <div class="glass p-4 flex items-center gap-3">
            <a href="{{ route('profile.show', $visit->viewer) }}" class="flex items-center gap-3 flex-1 min-w-0">
                <img src="{{ $visit->viewer->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover shrink-0" alt="">
                <div class="min-w-0">
                    <div class="font-bold truncate" style="color:var(--text)">{{ $visit->viewer->name }}</div>
                    <div class="text-xs muted" dir="ltr">{{ '@'.$visit->viewer->username }}</div>
                </div>
            </a>
            <div class="flex items-center gap-2 shrink-0">
                <span class="text-xs muted flex items-center gap-1"><x-icon name="clock" :size="13"/>{{ __('آخر زيارة :time', ['time' => $visit->updated_at->diffForHumans()]) }}</span>
                <form method="POST" data-follow action="{{ route('users.follow', $visit->viewer) }}">
                    @csrf
                    <button class="ib" style="width:34px;height:34px" title="{{ __('متابعة') }}"><x-icon name="plus" :size="15"/></button>
                </form>
            </div>
        </div>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="users" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('لسه محدش زار بروفايلك.') }}</div>
            <div class="text-sm muted mb-5">{{ __('أول ما حد يفتح بروفايلك هتشوفه هنا.') }}</div>
            <a href="{{ route('explore') }}" class="btn"><x-icon name="compass" :size="18"/>{{ __('استكشف وصال') }}</a>
        </div>
    @endforelse
</div>
@endsection
