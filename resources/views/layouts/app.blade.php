<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name', 'Wasal') }}</title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/css/wasal.css?v=8">
</head>
<body>
@php
    $isAr = app()->getLocale() === 'ar';
@endphp
@auth
@php
    $unreadMessages = \App\Models\Message::where('receiver_id', auth()->id())->whereNull('read_at')->count();
    $unreadNotes = auth()->user()->unreadNotifications->count();
    $cur = request()->route()?->getName() ?? '';
    $nav = [
        ['feed', 'home', $cur === 'feed', 0],
        ['explore', 'compass', $cur === 'explore' || $cur === 'search' || str_starts_with($cur, 'hashtags'), 0],
        ['chat.index', 'chat', str_starts_with($cur, 'chat'), $unreadMessages],
        ['notifications', 'bell', $cur === 'notifications', $unreadNotes],
        [null, 'user', str_starts_with($cur, 'profile') || str_starts_with($cur, 'stories'), 0],
    ];
    $trending = \App\Models\Hashtag::withCount('posts')->orderByDesc('posts_count')->limit(6)->get();
    $suggest = \App\Models\User::where('id', '!=', auth()->id())->whereNotIn('id', auth()->user()->following()->pluck('users.id'))->inRandomOrder()->limit(4)->get();
@endphp
<header class="topbar px-3 mb-4">
    <div class="glass pill desk">
        @foreach($nav as [$r, $ic, $on, $n])
            <a href="{{ $r ? route($r) : route('profile.show', auth()->user()) }}" class="{{ $on ? 'on' : '' }}">
                <x-icon :name="$ic"/>@if($n)<span class="dot">{{ $n }}</span>@endif
            </a>
        @endforeach
        @if(auth()->user()->is_admin)
            <a href="{{ route('admin.dashboard') }}" class="{{ str_starts_with($cur, 'admin') ? 'on' : '' }}"><x-icon name="shield"/></a>
        @endif
    </div>
</header>
    <a href="{{ route('feed') }}" class="fixed top-4 {{ $isAr ? 'right-4' : 'left-4' }} flex items-center gap-2 z-50">
        <span class="grad w-9 h-9 md:w-10 md:h-10 rounded-2xl flex items-center justify-center"><x-icon name="chat" :size="22"/></span>
        <span class="text-xl md:text-2xl font-bold grad-text">{{ __('وصال') }}</span>
    </a>
    <div class="glass pill fixed top-4 {{ $isAr ? 'left-4' : 'right-4' }} z-50" style="padding:5px">
        <button type="button" onclick="toggleTheme()" title="theme"><x-icon name="moon" class="theme-moon"/><x-icon name="sun" class="theme-sun" style="display:none"/></button>
        <a href="{{ route('lang.switch', $isAr ? 'en' : 'ar') }}" title="{{ $isAr ? 'English' : 'عربي' }}"><x-icon name="globe" :size="20"/></a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button title="{{ __('خروج') }}"><x-icon name="logout" :size="20"/></button></form>
    </div>


<div class="max-w-6xl mx-auto px-3 lg:px-6 grid gap-6 lg:grid-cols-[250px_minmax(0,1fr)_250px]">
    <aside class="hidden lg:block space-y-4 sticky top-24 self-start">
        <a href="{{ route('profile.show', auth()->user()) }}" class="glass glass-hover p-4 flex items-center gap-3">
            <img src="{{ auth()->user()->avatarUrl() }}" class="w-14 h-14 rounded-full object-cover" alt="">
            <div class="min-w-0"><div class="font-bold truncate">{{ auth()->user()->name }}</div><div class="text-xs muted truncate" dir="ltr">{{ '@'.auth()->user()->username }}</div></div>
        </a>
        <form method="GET" action="{{ route('search') }}" class="field-wrap"><x-icon name="search" :size="20"/><input name="q" placeholder="{{ __('دوّر على ناس...') }}" class="field"></form>
        @if($suggest->count())
        <div class="glass p-4">
            <h3 class="font-bold mb-2 flex items-center gap-2"><x-icon name="users" :size="18"/>{{ __('ناس ممكن تعرفهم') }}</h3>
            @foreach($suggest as $s)
                <div class="flex items-center gap-3 py-2">
                    <a href="{{ route('profile.show', $s) }}" class="flex items-center gap-3 min-w-0 flex-1">
                        <img src="{{ $s->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                        <div class="min-w-0"><div class="text-sm font-semibold truncate">{{ $s->name }}</div><div class="text-xs muted truncate" dir="ltr">{{ '@'.$s->username }}</div></div>
                    </a>
                    <form method="POST" action="{{ route('users.follow', $s) }}">@csrf<button class="ib" style="width:34px;height:34px" title="{{ __('متابعة') }}"><x-icon name="plus" :size="16"/></button></form>
                </div>
            @endforeach
        </div>
        @endif
    </aside>

    <main class="min-w-0 w-full max-w-2xl mx-auto fade-up">
        @include('partials.flash')
        @yield('content')
    </main>

    <aside class="hidden lg:block space-y-4 sticky top-24 self-start">
        <div class="glass p-4">
            <h3 class="font-bold mb-3 flex items-center gap-2"><x-icon name="hash" :size="18"/>{{ __('الأكثر تداولاً') }}</h3>
            <div class="flex flex-wrap gap-2">
                @forelse($trending as $h)
                    <a href="{{ route('hashtags.show', $h) }}" class="tag" dir="auto">#{{ $h->name }} <span class="muted text-xs">{{ $h->posts_count }}</span></a>
                @empty
                    <span class="muted text-sm">{{ __('لسه مفيش هاشتاجات.') }}</span>
                @endforelse
            </div>
        </div>
    </aside>
</div>

<nav class="glass tabbar">
    @foreach($nav as [$r, $ic, $on, $n])
        <a href="{{ $r ? route($r) : route('profile.show', auth()->user()) }}" class="{{ $on ? 'on' : '' }}"><x-icon :name="$ic"/>@if($n)<span class="dot">{{ $n }}</span>@endif</a>
    @endforeach
</nav>
@else
    <div class="fixed top-4 {{ $isAr ? 'left-4' : 'right-4' }} z-50 glass pill" style="padding:5px">
        <button type="button" onclick="toggleTheme()"><x-icon name="moon" class="theme-moon"/><x-icon name="sun" class="theme-sun" style="display:none"/></button>
        <a href="{{ route('lang.switch', $isAr ? 'en' : 'ar') }}"><x-icon name="globe" :size="20"/></a>
    </div>
    <main class="w-full">
        @include('partials.flash')
        @yield('content')
    </main>
@endauth
<script>
function syncThemeIcons(){const l=document.documentElement.dataset.theme==='light';document.querySelectorAll('.theme-moon').forEach(e=>e.style.display=l?'none':'');document.querySelectorAll('.theme-sun').forEach(e=>e.style.display=l?'':'none');}
function toggleTheme(){const n=document.documentElement.dataset.theme==='light'?'dark':'light';document.documentElement.dataset.theme=n;localStorage.setItem('theme',n);syncThemeIcons();}
syncThemeIcons();
document.addEventListener('submit', function (e) {
    const f = e.target;
    if (f.dataset.like === undefined) return;
    e.preventDefault();
    const btn = f.querySelector('button');
    const on = btn.classList.toggle('on');
    const n = btn.querySelector('.count');
    n.textContent = Math.max(0, parseInt(n.textContent || '0') + (on ? 1 : -1));
    const s = btn.querySelector('svg'); s.classList.remove('pop'); void s.offsetWidth; s.classList.add('pop');
    fetch(f.action, {method:'POST', body:new FormData(f), headers:{'X-Requested-With':'XMLHttpRequest'}});
});
</script>
@stack('scripts')
</body>
</html>
