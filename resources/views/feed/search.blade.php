@extends('layouts.app', ['title' => __('بحث - وصال')])

@section('content')
<div class="space-y-5">
    <form method="GET" action="{{ route('search') }}" class="glass p-3 flex gap-2 items-center">
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر على ناس أو بوستات أو جروبات أو صفحات...') }}" class="flex-1" style="border-radius:999px">
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('بحث') }}"><x-icon name="search" :size="18"/></button>
    </form>

    @if($q !== '')
        <div class="flex flex-wrap gap-2 pb-1">
            @foreach(['all' => __('الكل'), 'people' => __('ناس'), 'posts' => __('بوستات'), 'hashtags' => __('هاشتاجات'), 'groups' => __('جروبات'), 'pages' => __('صفحات'), 'events' => __('مناسبات')] as $key => $label)
                <a href="{{ route('search', $key === 'all' ? ['q' => $q] : ['q' => $q, 'type' => $key]) }}"
                   class="glass px-4 py-2 text-sm whitespace-nowrap {{ ($type ?? 'all') === $key ? 'grad' : '' }}"
                   style="{{ ($type ?? 'all') === $key ? 'color:var(--onacc)' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
    @endif

    @if($q === '')
        <div class="glass p-4 hidden" id="recent-searches">
            <div class="flex items-center justify-between mb-2">
                <h3 class="font-bold text-sm">{{ __('آخر بحث') }}</h3>
                <button type="button" id="recent-clear" class="text-xs muted">{{ __('امسح') }}</button>
            </div>
            <div class="flex flex-wrap gap-2" id="recent-list"></div>
        </div>
        <div class="glass p-8 text-center" style="color:var(--muted)">
            <div class="mb-4">{{ __('اكتب اسم أو كلمة للبحث') }}</div>
            <a href="{{ route('people') }}" class="btn"><x-icon name="users" :size="18"/>{{ __('أو شوف كل الناس على وصال') }}</a>
        </div>
    @else
        @if($hashtags->isNotEmpty())
            <section data-section="hashtags" class="space-y-2">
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

        @if($groups->isNotEmpty())
            <section data-section="groups" class="space-y-2">
                <h3 class="font-bold px-1">{{ __('جروبات') }}</h3>
                @foreach($groups as $group)
                    <a href="{{ route('groups.show', $group) }}" class="glass p-4 flex items-center justify-between gap-3">
                        <span class="flex items-center gap-3 min-w-0">
                            <span class="ib" style="background:rgba(255,255,255,.08)"><x-icon name="users" :size="18"/></span>
                            <span class="min-w-0">
                                <span class="font-bold block truncate">{{ $group->name }}</span>
                                <span class="text-xs block truncate" style="color:var(--muted)">
                                    {{ $group->privacy === 'private' ? __('جروب مقفول') : __('جروب مفتوح') }} · {{ $group->members_count }} {{ __('عضو') }}
                                </span>
                            </span>
                        </span>
                        <x-icon name="chev-l" :size="16"/>
                    </a>
                @endforeach
            </section>
        @endif

        @if($pages->isNotEmpty())
            <section data-section="pages" class="space-y-2">
                <h3 class="font-bold px-1">{{ __('صفحات') }}</h3>
                @foreach($pages as $page)
                    <a href="{{ route('pages.show', $page) }}" class="glass p-4 flex items-center justify-between gap-3">
                        <span class="flex items-center gap-3 min-w-0">
                            <span class="ib" style="background:rgba(255,255,255,.08)"><x-icon name="flag" :size="18"/></span>
                            <span class="min-w-0">
                                <span class="font-bold block truncate">{{ $page->name }}</span>
                                <span class="text-xs block truncate" style="color:var(--muted)">{{ $page->followers_count }} {{ __('متابع') }}</span>
                            </span>
                        </span>
                        <x-icon name="chev-l" :size="16"/>
                    </a>
                @endforeach
            </section>
        @endif

        @if($events->isNotEmpty())
            <section data-section="events" class="space-y-2">
                <h3 class="font-bold px-1">{{ __('مناسبات') }}</h3>
                @foreach($events as $event)
                    <a href="{{ route('events.show', $event) }}" class="glass p-4 flex items-center justify-between gap-3">
                        <span class="flex items-center gap-3 min-w-0">
                            <span class="ib" style="background:rgba(255,255,255,.08)"><x-icon name="clock" :size="18"/></span>
                            <span class="min-w-0">
                                <span class="font-bold block truncate">{{ $event->title }}</span>
                                <span class="text-xs block truncate" style="color:var(--muted)">{{ $event->starts_at?->translatedFormat('j M · g:i A') }} · {{ $event->going_count + $event->interested_count }} {{ __('مهتم') }}</span>
                            </span>
                        </span>
                        <x-icon name="chev-l" :size="16"/>
                    </a>
                @endforeach
            </section>
        @endif

        @if($users->isNotEmpty())
            <section data-section="people" class="space-y-2">
                <h3 class="font-bold px-1">{{ __('ناس') }}</h3>
                @foreach($users as $user)
                    <div class="glass p-4 flex items-center justify-between gap-3">
                        <a href="{{ route('profile.show', $user) }}" class="flex items-center gap-3 min-w-0">
                            <img src="{{ $user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                            <div class="min-w-0">
                                <div class="font-bold truncate {{ $user->nameClass(auth()->user()) }}">{{ $user->name }}</div>
                                <div class="text-xs truncate" style="color:var(--muted)" dir="ltr">{{ '@'.$user->username }}</div>
                            </div>
                        </a>
                        @if(auth()->id() !== $user->id)
                            <form method="POST" action="{{ route('users.follow', $user) }}" data-follow>
                                @csrf
                                <button class="ab {{ auth()->user()->isFollowing($user) ? '' : 'grad' }}" style="{{ auth()->user()->isFollowing($user) ? '' : 'color:var(--onacc)' }}">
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
            <section data-section="posts" class="space-y-3">
                <h3 class="font-bold px-1">{{ __('بوستات') }}</h3>
                @foreach($posts as $post)
                    @include('partials.post', ['post' => $post])
                @endforeach
            </section>
        @endif

        @if($users->isEmpty() && $posts->isEmpty() && $hashtags->isEmpty() && $groups->isEmpty() && $pages->isEmpty() && $events->isEmpty())
            <div class="glass p-8 text-center" style="color:var(--muted)">{{ __('مفيش نتائج لـ').' «'.$q.'»' }}</div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
// The searches he already ran, kept on this device so the box is not a blank slate.
(function () {
    var KEY = 'wasal_recent_searches';
    var q = @json($q);
    function read() {
        try {
            return JSON.parse(localStorage.getItem(KEY) || '[]').filter(function (x) { return typeof x === 'string' && x; }).slice(0, 8);
        } catch (e) { return []; }
    }
    function write(list) {
        try { localStorage.setItem(KEY, JSON.stringify(list.slice(0, 8))); } catch (e) {}
    }
    if (q) {
        var next = read().filter(function (x) { return x !== q; });
        next.unshift(q);
        write(next);
    }
    var box = document.getElementById('recent-searches');
    var holder = document.getElementById('recent-list');
    if (!box || !holder) return;
    var items = read();
    if (!items.length) return;
    items.forEach(function (text) {
        var chip = document.createElement('a');
        chip.className = 'glass px-4 py-2 text-sm';
        chip.href = @json(route('search')) + '?q=' + encodeURIComponent(text);
        chip.textContent = text;
        holder.appendChild(chip);
    });
    box.classList.remove('hidden');
    var clear = document.getElementById('recent-clear');
    if (clear) {
        clear.addEventListener('click', function () {
            write([]);
            holder.innerHTML = '';
            box.classList.add('hidden');
        });
    }
})();
</script>
@endpush
