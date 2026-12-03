@extends('layouts.app', ['title' => __('بحث - وصال')])

@section('content')
<div class="space-y-5">
    <form method="GET" action="{{ route('search') }}" class="glass p-3 flex gap-2 items-center">
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر على ناس أو بوستات أو هاشتاجات...') }}" class="flex-1" style="border-radius:999px">
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('بحث') }}"><x-icon name="search" :size="18"/></button>
    </form>

    @if($q === '')
        <div class="glass p-8 text-center" style="color:var(--muted)">{{ __('اكتب اسم أو كلمة للبحث') }}</div>
    @else
        @if($hashtags->isNotEmpty())
            <section class="space-y-2">
                <h3 class="font-bold px-1"># {{ __('هاشتاجات') }}</h3>
                <div class="flex flex-wrap gap-2">
                    @foreach($hashtags as $hashtag)
                        <a href="{{ route('hashtags.show', $hashtag->name) }}" class="glass px-4 py-2 text-sm">
                            #{{ $hashtag->name }}
                            <span style="color:var(--muted)">{{ $hashtag->posts_count }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @if($users->isNotEmpty())
            <section class="space-y-2">
                <h3 class="font-bold px-1">{{ __('ناس') }}</h3>
                @foreach($users as $user)
                    <div class="glass p-4 flex items-center justify-between gap-3">
                        <a href="{{ route('profile.show', $user) }}" class="flex items-center gap-3 min-w-0">
                            <img src="{{ $user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                            <div class="min-w-0">
                                <div class="font-bold truncate">{{ $user->name }}</div>
                                <div class="text-xs truncate" style="color:var(--muted)" dir="ltr">{{ '@'.$user->username }}</div>
                            </div>
                        </a>
                        @if(auth()->id() !== $user->id)
                            <form method="POST" action="{{ route('users.follow', $user) }}" data-follow>
                                @csrf
                                <button class="ib text-sm {{ auth()->user()->isFollowing($user) ? '' : 'grad' }}" style="{{ auth()->user()->isFollowing($user) ? '' : 'color:var(--onacc)' }}">
                                    {{ auth()->user()->isFollowing($user) ? __('إلغاء المتابعة') : __('متابعة') }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
                @if($users instanceof \Illuminate\Pagination\AbstractPaginator)
                    {{ $users->withQueryString()->links() }}
                @endif
            </section>
        @endif

        @if($posts->isNotEmpty())
            <section class="space-y-3">
                <h3 class="font-bold px-1">{{ __('بوستات') }}</h3>
                @foreach($posts as $post)
                    @include('partials.post', ['post' => $post])
                @endforeach
            </section>
        @endif

        @if($users->isEmpty() && $posts->isEmpty() && $hashtags->isEmpty())
            <div class="glass p-8 text-center" style="color:var(--muted)">{{ __('مفيش نتائج لـ').' «'.$q.'»' }}</div>
        @endif
    @endif
</div>
@endsection
