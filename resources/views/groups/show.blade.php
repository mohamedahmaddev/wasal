@extends('layouts.app', ['title' => $group->name.' - '.__('الجروبات')])

@if($group->isOpenToGuests())
    @section('og')
        @include('partials.og', [
            'ogType' => 'profile',
            'ogTitle' => $group->name.' - '.__('وصال'),
            'ogDescription' => $group->description ?: __('جروب :name على وصال', ['name' => $group->name]),
            'ogImage' => $group->coverUrl(),
            'ogUrl' => route('groups.show', $group),
        ])
    @endsection
@endif

@section('content')
<div class="space-y-5">
    <div class="glass p-5">
        @if($group->coverUrl())
            <div class="rounded-2xl overflow-hidden mb-4" style="height:180px">
                <img src="{{ $group->coverUrl() }}" alt="" class="w-full h-full object-cover">
            </div>
        @endif
        <div class="flex items-center gap-3">
            <span class="grad rounded-2xl flex items-center justify-center shrink-0" style="width:56px;height:56px"><x-icon name="users" :size="26"/></span>
            <div class="min-w-0 flex-1">
                <h1 class="font-bold text-lg truncate">{{ $group->name }}</h1>
                <div class="text-xs muted">
                    {{ $group->owner?->name }} · {{ $membersCount }} {{ __('عضو') }}
                    @if($group->privacy === 'private') · {{ __('مقفول') }} @endif
                </div>
            </div>

            @if($group->isAdmin(auth()->user()) || auth()->user()?->is_admin)
                <a href="{{ route('groups.edit', $group) }}" class="ib" style="width:36px;height:36px" title="{{ __('تعديل الجروب') }}"><x-icon name="edit" :size="18"/></a>
            @endif
            <button type="button" class="ib" style="width:36px;height:36px" title="{{ __('شارك الجروب') }}" aria-label="{{ __('شارك الجروب') }}"
                    data-share-url="{{ route('groups.show', $group) }}" data-share-title="{{ $group->name }}"
                    onclick="var u=this.dataset.shareUrl,t=this.dataset.shareTitle,me=this;if(navigator.share){navigator.share({title:t,url:u}).catch(function(){})}else{navigator.clipboard.writeText(u);me.title='{{ __('اتنسخ اللينك') }}'}"><x-icon name="send" :size="18"/></button>

            @if($isMember)
                @unless($group->isOwner(auth()->user()))
                    <form method="POST" action="{{ route('groups.leave', $group) }}">
                        @csrf
                        <button class="ab">{{ __('خروج من الجروب') }}</button>
                    </form>
                @endunless
            @elseif($myRequest)
                <form method="POST" action="{{ route('groups.request.cancel', $group) }}">
                    @csrf
                    @method('DELETE')
                    <button class="ab" title="{{ __('إلغاء الطلب') }}">{{ __('الطلب مرسل — إلغاء') }}</button>
                </form>
            @elseif(auth()->user() === null)
                <a href="{{ route('login') }}" class="btn" style="padding:.5rem 1.1rem">{{ __('سجّل دخول عشان تنضم') }}</a>
            @else
                <form method="POST" action="{{ route('groups.join', $group) }}">
                    @csrf
                    <button class="btn" style="padding:.5rem 1.1rem">{{ $group->privacy === 'private' ? __('طلب انضمام') : __('انضم') }}</button>
                </form>
            @endif
        </div>

        @if($group->description)
            <p class="mt-3 text-sm">{{ $group->description }}</p>
        @endif

        @if($isMember)
            <a href="{{ route('groups.members', $group) }}" class="text-xs mt-3 inline-block" style="color:var(--acc)">{{ __('كل الأعضاء') }} ({{ $membersCount }})</a>
        @endif

        @if($requests->count())
            <div class="mt-4 pt-3" style="border-top:1px solid var(--line)">
                <h2 class="font-bold text-sm mb-2">{{ __('طلبات انضمام') }} ({{ $requests->count() }})</h2>
                @foreach($requests as $r)
                    <div class="flex items-center gap-2 py-2">
                        <a href="{{ route('profile.show', $r->user) }}"><img src="{{ $r->user->avatarUrl() }}" class="w-8 h-8 rounded-full object-cover" alt=""></a>
                        <a href="{{ route('profile.show', $r->user) }}" class="min-w-0 flex-1">
                            <span class="font-bold block truncate text-sm {{ $r->user->nameClass(auth()->user()) }}">{{ $r->user->name }}</span>
                            <span class="text-xs muted" dir="ltr">{{ '@'.$r->user->username }}</span>
                        </a>
                        <form method="POST" action="{{ route('groups.requests.approve', [$group, $r]) }}">
                            @csrf
                            <button class="btn" style="padding:.35rem .9rem" title="{{ __('وافق') }}"><x-icon name="check" :size="16"/></button>
                        </form>
                        <form method="POST" action="{{ route('groups.requests.reject', [$group, $r]) }}">
                            @csrf
                            @method('DELETE')
                            <button class="ib" style="width:34px;height:34px;color:#fb7185" title="{{ __('ارفض') }}"><x-icon name="x" :size="16"/></button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        @if($members->count())
            <div class="flex items-center gap-2 mt-3 flex-wrap">
                @foreach($members as $m)
                    <a href="{{ route('profile.show', $m) }}" title="{{ $m->name }}">
                        <img src="{{ $m->avatarUrl() }}" class="w-8 h-8 rounded-full object-cover" alt="{{ $m->name }}">
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if($isMember)
        <div class="glass p-4">
            <form method="POST" action="{{ route('groups.posts.store', $group) }}" enctype="multipart/form-data" class="flex items-start gap-3">
                @csrf
                <img src="{{ auth()->user()->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover mt-1" alt="">
                <div class="flex-1 min-w-0">
                    <textarea data-mentions name="body" rows="2" required placeholder="{{ __('اكتب حاجة للجروب...') }}" class="w-full resize-none" style="border-radius:20px"></textarea>
                    <p class="text-xs muted" style="margin:0 0 6px">{{ __('اكتب @اسم_المستخدم عشان تذكر حد') }}</p>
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

    @if($posts === null)
        <div class="glass p-8 text-center muted">
            <x-icon name="lock" :size="34" class="mx-auto mb-2"/>
            {{ __('الجروب ده مقفول. انضم عشان تشوف اللي فيه.') }}
        </div>
    @else
        <form method="GET" action="{{ route('groups.show', $group) }}" class="glass p-2 mb-3" style="display:flex;gap:.5rem;align-items:center">
            <x-icon name="search" :size="18" class="muted"/>
            <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="{{ __('دوّر في بوستات الجروب...') }}"
                   style="flex:1;background:transparent;border:0;outline:0;color:inherit;padding:.35rem">
            <button class="btn" style="padding:.4rem 1rem">{{ __('بحث') }}</button>
        </form>
        @if(($q ?? '') !== '')
            <div class="glass p-3 mb-3 muted" style="font-size:.9rem">
                {{ __('نتايج البحث عن') }}: <strong>{{ $q }}</strong>
                <a href="{{ route('groups.show', $group) }}" style="margin-inline-start:.5rem">{{ __('امسح') }}</a>
            </div>
        @endif
        @forelse($posts as $post)
            @include('partials.post', ['post' => $post])
        @empty
            <div class="glass p-8 text-center muted">
                {{ ($q ?? '') !== '' ? __('مفيش بوست في الجروب بالكلمة دي.') : __('لسه مفيش بوستات في الجروب.') }}
            </div>
        @endforelse

        {{ $posts->withQueryString()->links() }}
    @endif
</div>
@endsection
