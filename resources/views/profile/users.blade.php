@extends('layouts.app', ['title' => __($title).' - '.$profileUser->name])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="users" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __($title) }}</h1>
            <p class="text-xs muted">{{ $profileUser->name }} · {{ $users->total() }}</p>
        </div>
        <a href="{{ route('profile.show', $profileUser) }}" class="ab">{{ __('البروفايل') }}</a>
    </div>

    @forelse($users as $user)
        <div class="glass p-4 flex items-center gap-3">
            <a href="{{ route('profile.show', $user) }}" class="flex items-center gap-3 flex-1 min-w-0">
                <img src="{{ $user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover shrink-0" alt="">
                <div class="min-w-0">
                    <div class="font-bold truncate {{ $user->nameClass(auth()->user()) }}" style="color:var(--text)">{{ $user->name }}</div>
                    <div class="text-xs muted" dir="ltr">{{ '@'.$user->username }}</div>
                </div>
            </a>
            @if(auth()->id() !== $user->id)
                <form method="POST" data-follow action="{{ route('users.follow', $user) }}" class="shrink-0">
                    @csrf
                    <button class="ab {{ auth()->user()->isFollowing($user) ? '' : 'grad' }}" style="{{ auth()->user()->isFollowing($user) ? '' : 'color:var(--onacc)' }}">
                        <x-icon name="{{ auth()->user()->isFollowing($user) ? 'check' : 'plus' }}" :size="15"/>{{ auth()->user()->isFollowing($user) ? __('إلغاء المتابعة') : __('متابعة') }}
                    </button>
                </form>
            @endif
        </div>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="users" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش حد هنا لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ __('أول ما يبقى فيه ناس هتلاقيهم هنا.') }}</div>
            <a href="{{ route('explore') }}" class="btn"><x-icon name="compass" :size="18"/>{{ __('استكشف وصال') }}</a>
        </div>
    @endforelse

    {{ $users->links() }}
</div>
@endsection
