@extends('layouts.app', ['title' => $page->name.' - '.__('الصفحات')])

@if($page->isOpenToGuests())
    @section('og')
        @include('partials.og', [
            'ogType' => 'profile',
            'ogTitle' => $page->name.' - '.__('وصال'),
            'ogDescription' => $page->about ?: __('صفحة :name على وصال', ['name' => $page->name]),
            'ogImage' => $page->coverUrl(),
            'ogUrl' => route('pages.show', $page),
        ])
    @endsection
@endif

@section('content')
<div class="space-y-5">
    <div class="glass p-5">
        @if($page->coverUrl())
            <div class="rounded-2xl overflow-hidden mb-4" style="height:180px">
                <img src="{{ $page->coverUrl() }}" alt="" class="w-full h-full object-cover">
            </div>
        @endif
        <div class="flex items-center gap-3">
            <span class="grad rounded-2xl flex items-center justify-center shrink-0" style="width:56px;height:56px"><x-icon name="flag" :size="26"/></span>
            <div class="min-w-0 flex-1">
                <h1 class="font-bold text-lg truncate">{{ $page->name }}</h1>
                <div class="text-xs muted">{{ __($page->category) }} · <span id="page-followers">{{ $followersCount }}</span> {{ __('متابع') }} · {{ $page->owner?->name }}</div>
            </div>

            @if($page->isOwner(auth()->user()) || auth()->user()?->is_admin)
                <a href="{{ route('pages.edit', $page) }}" class="ib" style="width:36px;height:36px" title="{{ __('تعديل الصفحة') }}"><x-icon name="edit" :size="18"/></a>
            <button type="button" class="ib" style="width:36px;height:36px" title="{{ __('شارك الصفحة') }}" aria-label="{{ __('شارك الصفحة') }}"
                    data-share-url="{{ route('pages.show', $page) }}" data-share-title="{{ $page->name }}"
                    onclick="var u=this.dataset.shareUrl,t=this.dataset.shareTitle,me=this;if(navigator.share){navigator.share({title:t,url:u}).catch(function(){})}else{navigator.clipboard.writeText(u);me.title='{{ __('اتنسخ اللينك') }}'}"><x-icon name="send" :size="18"/></button>
            @elseif(auth()->user() === null)
                <a href="{{ route('login') }}" class="btn" style="padding:.5rem 1.1rem">{{ __('سجّل دخول عشان تتابع') }}</a>
            @else
                <form method="POST" action="{{ route('pages.follow', $page) }}" data-page-follow>
                    @csrf
                    <button type="submit" class="{{ $isFollowing ? 'ab' : 'btn' }}" style="padding:.5rem 1.1rem"
                            data-following="{{ $isFollowing ? '1' : '0' }}"
                            data-on-text="{{ __('إلغاء المتابعة') }}"
                            data-off-text="{{ __('متابعة') }}"
                            data-on-class="ab"
                            data-off-class="btn">{{ $isFollowing ? __('إلغاء المتابعة') : __('متابعة') }}</button>
                </form>
            @endif
        </div>

        @if($page->about)
            <p class="mt-3 text-sm">{{ $page->about }}</p>
        @endif
    </div>

    @if($page->isOwner(auth()->user()))
        <div class="glass p-4">
            <form method="POST" action="{{ route('pages.posts.store', $page) }}" enctype="multipart/form-data" class="flex items-start gap-3">
                @csrf
                <img src="{{ auth()->user()->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover mt-1" alt="">
                <div class="flex-1 min-w-0">
                    <textarea data-mentions name="body" rows="2" required placeholder="{{ __('اكتب حاجة على الصفحة...') }}" class="w-full resize-none" style="border-radius:20px"></textarea>
                    <div class="flex items-center justify-between mt-2">
                        <label class="ib cursor-pointer" title="{{ __('صورة') }}"><x-icon name="image" :size="20"/>
                            <input type="file" name="image" accept="image/*" class="hidden">
                        </label>
                        @include('partials.poll-composer')
                        <button class="btn" style="padding:.55rem 1.2rem"><x-icon name="send" :size="16"/>{{ __('انشر') }}</button>
                    </div>
                </div>
            </form>
        </div>
    @endif

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="glass p-8 text-center muted">{{ __('لسه مفيش بوستات على الصفحة.') }}</div>
    @endforelse

    {{ $posts->withQueryString()->links() }}
</div>
@endsection
