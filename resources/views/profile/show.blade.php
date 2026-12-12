@extends('layouts.app', ['title' => $profileUser->name.' - '.__('وصال')])

@section('og')
    @include('partials.og', [
        'ogType' => 'profile',
        'ogTitle' => $profileUser->name.' (@'.$profileUser->username.')',
        'ogDescription' => $profileUser->bio ?: __('بروفايل :name على وصال', ['name' => $profileUser->name]),
        'ogImage' => $profileUser->avatarUrl(),
        'ogUrl' => route('profile.show', $profileUser),
    ])
@endsection

@section('content')
<div class="profile-page space-y-5">
    <div class="glass overflow-hidden">
        <div class="h-36 grad" id="cover" style="background-image:{{ $profileUser->coverUrl() ? 'url('.$profileUser->coverUrl().')' : 'linear-gradient(135deg,var(--ga),var(--gb) 60%,#f472b6)' }};background-size:cover;background-position:center;position:relative">
            @if(auth()->id() === $profileUser->id)
                <label class="ib" title="{{ __('غيّر الغلاف') }}" style="position:absolute;inset-inline-end:12px;bottom:12px;background:rgba(0,0,0,.45);color:#fff;cursor:pointer;backdrop-filter:blur(4px)">
                    <x-icon name="image" :size="18"/>
                    <input type="file" id="cover-input" accept="image/*" class="hidden">
                </label>
            @endif
            <button type="button" class="ib" title="{{ __('شارك البروفايل') }}" aria-label="{{ __('شارك البروفايل') }}"
                    style="position:absolute;inset-inline-start:12px;top:12px;background:rgba(0,0,0,.45);color:#fff;backdrop-filter:blur(4px)"
                    data-share-url="{{ route('profile.show', $profileUser) }}"
                    data-share-title="{{ $profileUser->name }}"
                    onclick="var u=this.dataset.shareUrl,t=this.dataset.shareTitle,me=this;if(navigator.share){navigator.share({title:t,url:u}).catch(function(){})}else{navigator.clipboard.writeText(u);me.title='{{ __('اتنسخ اللينك') }}'}"><x-icon name="send" :size="18"/></button>
        </div>
        <div class="profile-inset px-6 pb-5">
            {{-- On a phone the action buttons wrap under the avatar instead of
                 fighting it for the same row, which used to overlap the picture. --}}
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                @if($hasStories)
                    {{-- A ring on the avatar when there is something to watch, the same
                         cue the feed's story row uses. --}}
                    <a href="{{ route('stories.show', $profileUser) }}" class="rounded-full shrink-0 self-start sm:self-auto -mt-10 sm:-mt-12" style="padding:3px;background:linear-gradient(135deg,var(--acc),#a855f7);position:relative;z-index:2;display:block" title="{{ __('الستوري') }}">
                        <img src="{{ $profileUser->avatarUrl() }}" data-avatar class="profile-avatar w-20 h-20 sm:w-24 sm:h-24 rounded-full object-cover" style="border:3px solid var(--bg);display:block" alt="">
                    </a>
                @else
                    <img src="{{ $profileUser->avatarUrl() }}" data-avatar class="profile-avatar w-20 h-20 sm:w-24 sm:h-24 rounded-full object-cover -mt-10 sm:-mt-12 shrink-0 self-start sm:self-auto" style="border:4px solid var(--bg);position:relative;z-index:2" alt="">
                @endif
                <div class="profile-actions flex items-center gap-2 flex-wrap pb-1 w-full sm:w-auto sm:justify-end">
                    @if(auth()->id() === $profileUser->id)
                        <a href="{{ route('profile.edit') }}" class="btn"><x-icon name="edit" :size="18"/>{{ __('تعديل البروفايل') }}</a>
                        <a href="{{ route('stories.archive') }}" class="ib" title="{{ __('أرشيف الستوريات') }}"><x-icon name="archive" :size="20"/></a>
                        <button type="button" class="ib" title="{{ __('كود البروفايل') }}" onclick="var p=document.getElementById('qr-panel');p.style.display=p.style.display==='none'?'':'none'"><x-icon name="link" :size="20"/></button>
                    @elseif(auth()->check())
                        @php($following = auth()->user()->isFollowing($profileUser))
                        @php($pending = ! $following && auth()->user()->sentFollowRequests()->where('users.id', $profileUser->id)->exists())
                        <form method="POST" data-follow action="{{ route('users.follow', $profileUser) }}">
                            @csrf
                            <button class="btn {{ $following || $pending ? 'btn-soft' : '' }}">
                                <x-icon name="{{ $following ? 'check' : ($pending ? 'clock' : 'plus') }}" :size="18"/>
                                {{ $following ? __('إلغاء المتابعة') : ($pending ? __('طلب مرسل') : __('متابعة')) }}
                            </button>
                        </form>
                        @if(auth()->user()->canMessage($profileUser))
                            <a href="{{ route('chat.show', $profileUser) }}" class="ib" title="{{ __('رسالة') }}"><x-icon name="chat" :size="20"/></a>
                            <button type="button" class="ib" data-call="audio" data-call-to="{{ $profileUser->username }}"
                                    title="{{ __('مكالمة صوتية') }}" aria-label="{{ __('مكالمة صوتية') }}"><x-icon name="phone" :size="20"/></button>
                            <button type="button" class="ib" data-call="video" data-call-to="{{ $profileUser->username }}"
                                    title="{{ __('مكالمة فيديو') }}" aria-label="{{ __('مكالمة فيديو') }}"><x-icon name="video" :size="20"/></button>
                        @endif
                        @php($isMuted = auth()->user()->hasMuted($profileUser))
                        <form method="POST" action="{{ route('settings.mute', $profileUser) }}" data-mute>
                            @csrf
                            <button class="ib {{ $isMuted ? 'on' : '' }}" title="{{ $isMuted ? __('إلغاء الكتم') : __('كتم') }}" aria-label="{{ $isMuted ? __('إلغاء الكتم') : __('كتم') }}">
                                <x-icon name="{{ $isMuted ? 'check' : 'bell' }}" :size="20"/>
                            </button>
                        </form>
                        @php($isBlocked = auth()->user()->hasBlocked($profileUser))
                        <form method="POST" action="{{ route('users.block', $profileUser) }}" data-block
                              data-confirm="{{ __('تعمل بلوك لـ :name؟', ['name' => $profileUser->name]) }}"
                              data-confirm-text="{{ __('هيختفي من الفيد والبحث، ومش هيقدر يبعتلك رسايل. تقدر تلغي الحظر في أي وقت من الإعدادات.') }}"
                              data-confirm-yes="{{ __('بلوك') }}">
                            @csrf
                            <button class="ib {{ $isBlocked ? 'on' : '' }}" style="{{ $isBlocked ? '' : 'color:#fb7185' }}" title="{{ $isBlocked ? __('إلغاء الحظر') : __('بلوك') }}">
                                <x-icon name="{{ $isBlocked ? 'check' : 'ban' }}" :size="20"/>
                            </button>
                        </form>
                        <button type="button" class="ib" title="{{ __('إبلاغ') }}" data-report-open data-report-url="{{ route('users.report', $profileUser) }}"><x-icon name="flag" :size="20"/></button>
                    @else
                        {{-- A guest is reading a shared profile: follow and message need an account. --}}
                        <a href="{{ route('register') }}" class="btn"><x-icon name="plus" :size="18"/>{{ __('متابعة') }}</a>
                    @endif
                </div>
            </div>
            <h1 class="text-2xl font-bold mt-3 flex flex-wrap items-center justify-center gap-2 {{ $profileUser->nameClass(auth()->user()) }}">
                <span class="profile-wrap" dir="auto">{{ $profileUser->name }}</span>
                @if($profileUser->is_private)
                    <span class="ab text-xs flex items-center gap-1" title="{{ __('حساب خاص') }}"><x-icon name="lock" :size="13"/>{{ __('حساب خاص') }}</span>
                @endif
            </h1>
            <div class="muted text-sm"><span class="profile-wrap" dir="ltr">{{ '@'.$profileUser->username }}</span></div>
            @if($profileUser->bio)<p class="profile-wrap mt-3 muted leading-7">{{ $profileUser->bio }}</p>@endif
            @if(($mutual ?? 0) > 0)
                <p class="mt-2 text-xs" style="color:var(--acc)"><x-icon name="users" :size="14"/> {{ __('متابَع من :n من اللي بتتابعهم', ['n' => $mutual]) }}</p>
            @endif
            @if(auth()->id() === $profileUser->id && (blank($profileUser->bio) || blank($profileUser->avatar)))
                {{-- A brand new account looks empty to everyone else. Nudge him to fill it. --}}
                <a href="{{ route('profile.edit') }}" class="glass glass-hover p-4 mt-4 flex items-center gap-3">
                    <x-icon name="edit" :size="20"/>
                    <span class="text-sm flex-1 text-start">
                        <strong class="block">{{ __('خلّي بروفايلك يبان أحسن') }}</strong>
                        <span class="muted text-xs">
                            {{ blank($profileUser->avatar) ? __('ضيف صورة') : '' }}{{ blank($profileUser->avatar) && blank($profileUser->bio) ? ' · ' : '' }}{{ blank($profileUser->bio) ? __('اكتب نبذة عنك') : '' }}
                        </span>
                    </span>
                    <x-icon name="chev-l" :size="18"/>
                </a>
            @endif

            <div class="profile-stats grid grid-cols-3 gap-3 mt-5 text-center">
                <div class="glass py-3" style="border-radius:20px"><div class="font-bold text-xl">{{ $profileUser->posts_count }}</div><div class="muted text-xs flex items-center justify-center gap-1"><x-icon name="image" :size="14"/>{{ __('بوستات') }}</div></div>
                <a href="{{ route('profile.followers', $profileUser) }}" class="glass glass-hover py-3" style="border-radius:20px"><div class="font-bold text-xl">{{ $profileUser->followers_count }}</div><div class="muted text-xs flex items-center justify-center gap-1"><x-icon name="users" :size="14"/>{{ __('متابِع') }}</div></a>
                <a href="{{ route('profile.following', $profileUser) }}" class="glass glass-hover py-3" style="border-radius:20px"><div class="font-bold text-xl">{{ $profileUser->following_count }}</div><div class="muted text-xs flex items-center justify-center gap-1"><x-icon name="user" :size="14"/>{{ __('بيتابع') }}</div></a>
            </div>

            @if(auth()->id() === $profileUser->id)
                <a href="{{ route('profile.visitors', $profileUser) }}" class="glass glass-hover mt-3 p-3 flex items-center justify-between" style="border-radius:20px">
                    <span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="users" :size="18"/>{{ __('مين زار بروفايلك') }}</span>
                    <span class="flex items-center gap-2"><span class="tag">{{ $visitorCount }}</span><x-icon name="chev-l" :size="16"/></span>
                </a>
            @endif
        </div>
    </div>

    @if(auth()->id() === $profileUser->id)
        <div class="glass p-4 text-center" id="qr-panel" style="display:none">
            <img src="{{ route('profile.qr', $profileUser) }}" alt="{{ __('كود البروفايل') }}" style="width:200px;height:200px;margin:0 auto;border-radius:12px">
            <p class="profile-wrap text-xs muted mt-2" dir="ltr">{{ route('profile.show', $profileUser) }}</p>
        </div>
    @endif

    @if($highlights->isNotEmpty())
        <div class="glass p-4">
            <div class="flex items-center gap-2 mb-3">
                <span class="ib" style="width:34px;height:34px"><x-icon name="archive" :size="18"/></span>
                <h2 class="font-bold">{{ __('الهايلايتس') }}</h2>
                @if(auth()->id() === $profileUser->id)
                    <a href="{{ route('stories.archive') }}" class="text-xs muted" style="margin-inline-start:auto">{{ __('أضف من الأرشيف') }}</a>
                @endif
            </div>
            <div class="flex gap-4 overflow-x-auto pb-1">
                @foreach($highlights as $highlight)
                    <div class="text-center shrink-0" style="width:78px">
                        <a href="{{ route('highlights.show', $highlight) }}" class="block">
                            <span class="block rounded-full overflow-hidden" style="width:72px;height:72px;margin:0 auto;border:2px solid var(--ga);background:var(--soft)">
                                @if($highlight->coverUrl())
                                    <img src="{{ $highlight->coverUrl() }}" class="w-full h-full object-cover" alt="">
                                @else
                                    <span class="w-full h-full block" style="background:linear-gradient(160deg,var(--ga),var(--gb))"></span>
                                @endif
                            </span>
                            <span class="block text-xs mt-1 truncate">{{ $highlight->title }}</span>
                        </a>
                        @if(auth()->id() === $profileUser->id)
                            <form method="POST" action="{{ route('highlights.destroy', $highlight) }}" data-confirm="{{ __('تشيل الهايلايت؟') }}">
                                @csrf @method('DELETE')
                                <button class="text-[10px] muted" style="margin-top:2px">{{ __('مسح') }}</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="profile-toolbar flex flex-wrap gap-2 items-center">
        <a href="{{ route('profile.show', ['user' => $profileUser, 'sort' => $sort]) }}"
           class="glass px-4 py-2 text-sm {{ $tab === 'posts' ? 'grad' : '' }}"
           style="{{ $tab === 'posts' ? 'color:var(--onacc)' : '' }}">{{ __('بوستات') }}</a>
        <a href="{{ route('profile.show', ['user' => $profileUser, 'tab' => 'media', 'sort' => $sort]) }}"
           class="glass px-4 py-2 text-sm {{ $tab === 'media' ? 'grad' : '' }}"
           style="{{ $tab === 'media' ? 'color:var(--onacc)' : '' }}">{{ __('وسائط') }}</a>
        <a href="{{ route('profile.show', ['user' => $profileUser, 'tab' => 'events']) }}"
           class="glass px-4 py-2 text-sm {{ $tab === 'events' ? 'grad' : '' }}"
           style="{{ $tab === 'events' ? 'color:var(--onacc)' : '' }}"
           data-profile-tab="events">{{ __('مناسبات') }}</a>

        @if($tab === 'posts')
            <div class="profile-sort flex flex-wrap gap-1">
                <a href="{{ route('profile.show', ['user' => $profileUser, 'sort' => 'latest']) }}"
                   class="glass px-3 py-1.5 text-xs {{ $sort === 'latest' ? 'grad' : '' }}"
                   style="{{ $sort === 'latest' ? 'color:var(--onacc)' : '' }}"
                   data-profile-sort="latest">{{ __('الأحدث') }}</a>
                <a href="{{ route('profile.show', ['user' => $profileUser, 'sort' => 'top']) }}"
                   class="glass px-3 py-1.5 text-xs {{ $sort === 'top' ? 'grad' : '' }}"
                   style="{{ $sort === 'top' ? 'color:var(--onacc)' : '' }}"
                   data-profile-sort="top">{{ __('الأكثر تفاعلًا') }}</a>
            </div>
        @endif
    </div>

    @if(! $canSeePosts)
        <div class="glass p-8 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="lock" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('حساب خاص') }}</div>
            <div class="text-sm muted">{{ __('البوستات دي للمتابعين اللي وافق عليهم بس.') }}</div>
        </div>
    @elseif($tab === 'events')
        @if($events->isEmpty())
            <div class="glass p-8 text-center muted">{{ __('مفيش مناسبات لسه.') }}</div>
        @else
            <div class="space-y-2">
                @foreach($events as $event)
                    <a href="{{ route('events.show', $event) }}" class="glass p-3 flex items-center gap-3" data-profile-event="{{ $event->id }}">
                        @if($event->cover)
                            <img src="{{ $event->coverUrl() }}" class="w-12 h-12 rounded-xl object-cover shrink-0" alt="">
                        @else
                            <span class="ib shrink-0" style="width:44px;height:44px"><x-icon name="clock" :size="20"/></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold truncate">{{ $event->title }}</div>
                            <div class="text-xs muted">
                                {{ $event->starts_at->translatedFormat('D j M · g:i A') }}
                                @if($event->place) · {{ $event->place }} @endif
                                @if($event->startsIn()) · <span style="color:var(--acc)">{{ $event->startsIn() }}</span> @endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    @elseif($tab === 'media')
        @if($posts->isEmpty())
            <div class="glass p-8 text-center muted">{{ __('مفيش صور لسه.') }}</div>
        @else
            <div class="grid grid-cols-3 gap-1" data-media-grid>
                @foreach($posts as $post)
                    <a href="{{ route('posts.show', $post) }}" class="block" style="aspect-ratio:1">
                        <img src="{{ $post->imageThumbUrl() }}" class="w-full h-full object-cover" style="border-radius:12px" alt="">
                    </a>
                @endforeach
            </div>
        @endif
    @else
        @forelse($posts as $post)
            @include('partials.post', ['post' => $post])
        @empty
            <div class="glass p-8 text-center muted">{{ __('مفيش بوستات لسه.') }}</div>
        @endforelse
    @endif

    {{ $posts->withQueryString()->links() }}
</div>
@include('partials.cover-upload')
@endsection
