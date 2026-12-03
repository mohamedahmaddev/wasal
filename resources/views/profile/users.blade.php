@extends('layouts.app', ['title' => __($title).' - '.$profileUser->name])

@section('content')
<div class="space-y-4">
    <h2 class="text-xl font-bold text-gray-700">{{ __($title) }} — {{ $profileUser->name }}</h2>

    @forelse($users as $user)
        <div class="bg-white rounded-2xl shadow p-4 flex items-center justify-between">
            <a href="{{ route('profile.show', $user) }}" class="flex items-center gap-3">
                <img src="{{ $user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                <div>
                    <div class="font-bold text-gray-800">{{ $user->name }}</div>
                    <div class="text-xs text-gray-400" dir="ltr">{{ '@'.$user->username }}</div>
                </div>
            </a>
            @if(auth()->id() !== $user->id)
                <form method="POST" data-follow action="{{ route('users.follow', $user) }}">
                    @csrf
                    <button class="rounded-lg px-4 py-1.5 text-sm font-bold {{ auth()->user()->isFollowing($user) ? 'bg-gray-200 text-gray-700' : 'bg-teal-700 text-white' }}">
                        {{ auth()->user()->isFollowing($user) ? __('إلغاء المتابعة') : __('متابعة') }}
                    </button>
                </form>
            @endif
        </div>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش حد هنا لسه.') }}</div>
    @endforelse

    {{ $users->links() }}
</div>
@endsection
