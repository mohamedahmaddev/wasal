@extends('layouts.app', ['title' => $profileUser->name.' - '.__('وصال')])

@section('content')
<div class="space-y-5">
    <div class="bg-white rounded-2xl shadow p-6">
        <div class="flex items-center gap-5">
            <img src="{{ $profileUser->avatarUrl() }}" class="w-24 h-24 rounded-full object-cover border-4 border-teal-100" alt="">
            <div class="flex-1">
                <h1 class="text-2xl font-bold text-gray-800">{{ $profileUser->name }}</h1>
                <div class="text-gray-400 text-sm mb-2" dir="ltr">{{ '@'.$profileUser->username }}</div>
                @if($profileUser->bio)
                    <p class="text-gray-600">{{ $profileUser->bio }}</p>
                @endif
            </div>
            <div class="flex flex-col gap-2">
                @if(auth()->id() === $profileUser->id)
                    <a href="{{ route('profile.edit') }}" class="bg-gray-200 text-gray-700 rounded-lg px-4 py-2 text-sm font-bold hover:bg-gray-300 text-center">{{ __('تعديل البروفايل') }}</a>
                @else
                    <form method="POST" action="{{ route('users.follow', $profileUser) }}">
                        @csrf
                        <button class="w-full rounded-lg px-5 py-2 text-sm font-bold {{ auth()->user()->isFollowing($profileUser) ? 'bg-gray-200 text-gray-700 hover:bg-gray-300' : 'bg-teal-700 text-white hover:bg-teal-800' }}">
                            {{ auth()->user()->isFollowing($profileUser) ? __('إلغاء المتابعة') : __('متابعة') }}
                        </button>
                    </form>
                    @if(auth()->user()->canMessage($profileUser))
                        <a href="{{ route('chat.show', $profileUser) }}" class="bg-teal-50 text-teal-700 rounded-lg px-4 py-2 text-sm font-bold hover:bg-teal-100 text-center">💬 {{ __('رسالة') }}</a>
                    @endif
                    <div class="flex gap-2 justify-center text-xs">
                        <form method="POST" action="{{ route('users.block', $profileUser) }}">
                            @csrf
                            <button class="text-red-400 hover:underline">{{ __('بلوك') }}</button>
                        </form>
                        <span class="text-gray-300">|</span>
                        <form method="POST" action="{{ route('users.report', $profileUser) }}" onsubmit="event.preventDefault(); this.reason.value = prompt('{{ __('سبب البلاغ؟') }}') || ''; if (this.reason.value !== '') this.submit();">
                            @csrf
                            <input type="hidden" name="reason">
                            <button class="text-gray-400 hover:underline">{{ __('إبلاغ') }}</button>
                        </form>
                    </div>
                @endif
            </div>
        </div>
        <div class="flex gap-8 mt-5 border-t pt-4 text-center">
            <div><span class="font-bold text-lg">{{ $profileUser->posts_count }}</span> <span class="text-gray-500 text-sm">{{ __('بوستات') }}</span></div>
            <a href="{{ route('profile.followers', $profileUser) }}"><span class="font-bold text-lg">{{ $profileUser->followers_count }}</span> <span class="text-gray-500 text-sm">{{ __('متابِع') }}</span></a>
            <a href="{{ route('profile.following', $profileUser) }}"><span class="font-bold text-lg">{{ $profileUser->following_count }}</span> <span class="text-gray-500 text-sm">{{ __('بيتابع') }}</span></a>
        </div>
        @if(auth()->id() === $profileUser->id)
            <div class="border-t mt-4 pt-3">
                <a href="{{ route('stories.archive') }}" class="text-sm text-teal-700 hover:underline">🗂 {{ __('أرشيف الستوريات') }}</a>
            </div>
        @endif
    </div>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش بوستات لسه.') }}</div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
