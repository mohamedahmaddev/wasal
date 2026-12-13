<!DOCTYPE html>
<html @if(request()->routeIs('chat.show')) class="chat-viewport" @endif lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    {{-- Every in-place upload and socket subscription reads this token. --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name', 'Wasal') }}</title>
    @hasSection('og')
        @yield('og')
    @else
        @include('partials.og', [
            'ogTitle' => in_array(request()->path(), ['/', 'login', 'register'], true) ? __('وصال — منصة التواصل العربي') : ($title ?? __('وصال')),
            'ogDescription' => __('منصة عربية للتواصل: بوستات، شات، مجموعات، مناسبات، ومكالمات.'),
            'ogUrl' => url()->current(),
        ])
    @endif
    @yield('head')
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#7c5cff">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="وصال">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png">
    <link rel="stylesheet" href="/css/wasal.css?v=21">
    <script>if ('serviceWorker' in navigator) window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });</script>
    <link rel="stylesheet" href="/css/wasal-tailwind.css?v={{ @filemtime(public_path('css/wasal-tailwind.css')) }}">
</head>
<body>
@auth
<header class="topbar px-3 mb-4">
    <div class="glass pill desk">
        @foreach($nav as [$r, $ic, $on, $n])
            <a href="{{ $r ? route($r) : route('profile.show', auth()->user()) }}" class="{{ $on ? 'on' : '' }}" data-nav="{{ $r ?? 'profile' }}">
                <x-icon :name="$ic"/>@if($n)<span class="dot">{{ $n }}</span>@endif
            </a>
        @endforeach
        @if(auth()->user()->is_admin)
            <a href="{{ route('admin.dashboard') }}" title="{{ __('لوحة الأدمن') }}" aria-label="{{ __('لوحة الأدمن') }}" class="{{ str_starts_with($cur, 'admin') ? 'on' : '' }}"><x-icon name="shield"/></a>
        @endif
    </div>
</header>
    <a href="{{ route('feed') }}" class="app-top-brand fixed top-4 {{ $isAr ? 'right-4' : 'left-4' }} flex items-center gap-2 z-50">
        <span class="grad w-9 h-9 md:w-10 md:h-10 rounded-2xl flex items-center justify-center"><x-icon name="chat" :size="22"/></span>
        <span class="text-xl md:text-2xl font-bold grad-text">{{ __('وصال') }}</span>
    </a>
    <div class="glass pill fixed top-4 {{ $isAr ? 'left-4' : 'right-4' }} z-50" style="padding:5px">
        <button type="button" onclick="openSearch()" title="{{ __('بحث') }}" aria-label="{{ __('بحث') }}"><x-icon name="search" :size="20"/></button>
        <button type="button" onclick="toggleTheme()" title="theme"><x-icon name="moon" class="theme-moon"/><x-icon name="sun" class="theme-sun" style="display:none"/></button>
        <button type="button" data-sound-toggle class="ib" aria-label="{{ __('أصوات التنبيه') }}" aria-pressed="true"></button>
        <a href="{{ route('lang.switch', $isAr ? 'en' : 'ar') }}" class="hide-sm" title="{{ $isAr ? 'English' : 'عربي' }}"><x-icon name="globe" :size="20"/></a>
        <a href="{{ route('settings.index') }}" title="{{ __('الإعدادات') }}" aria-label="{{ __('الإعدادات') }}"><x-icon name="settings" :size="20"/></a>
        <form method="POST" action="{{ route('logout') }}" class="hide-sm">@csrf<button title="{{ __('خروج') }}"><x-icon name="logout" :size="20"/></button></form>
    </div>


<div class="app-columns max-w-6xl mx-auto px-3 lg:px-6 grid gap-6 lg:grid-cols-[250px_minmax(0,1fr)_250px]">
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
                    <form method="POST" data-follow action="{{ route('users.follow', $s) }}">@csrf<button class="ib" data-icon style="width:34px;height:34px" title="{{ __('متابعة') }}"><x-icon name="plus" :size="16"/></button></form>
                </div>
            @endforeach
            <a href="{{ route('people') }}" class="ab mt-2 w-full justify-center"><x-icon name="users" :size="15"/>{{ __('شوف كل الناس') }}</a>
        </div>
        @endif
        <a href="{{ route('people') }}" class="ab w-full justify-center"><x-icon name="users" :size="15"/>{{ __('كل الناس على وصال') }}</a>
    </aside>

    <main class="app-main min-w-0 w-full max-w-2xl mx-auto fade-up">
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
            <a href="{{ route('hashtags.index') }}" class="text-xs font-bold mt-3 inline-flex items-center gap-1" style="color:var(--acc)"><x-icon name="hash" :size="14"/>{{ __('كل الهاشتاجات') }}</a>
        </div>
        <div class="glass p-4">
            <h3 class="font-bold mb-2 flex items-center gap-2"><x-icon name="chat" :size="18"/>{{ __('وصال على الموبايل') }}</h3>
            <p class="muted text-sm mb-3">{{ __('نفس حسابك، والإشعارات بتظهرلك جوه التطبيق على طول.') }}</p>
            <a href="{{ route('app.download') }}" class="ab w-full justify-center"><x-icon name="send" :size="15"/>{{ __('حمّل تطبيق الأندرويد') }}</a>
        </div>
    </aside>
</div>

<nav class="glass tabbar">
    @foreach($nav as [$r, $ic, $on, $n])
        <a href="{{ $r ? route($r) : route('profile.show', auth()->user()) }}" class="{{ $on ? 'on' : '' }}" data-nav="{{ $r ?? 'profile' }}"><x-icon :name="$ic"/>@if($n)<span class="dot">{{ $n }}</span>@endif</a>
    @endforeach
    @if(auth()->user()->is_admin)
        <a href="{{ route('admin.dashboard') }}" title="{{ __('لوحة الأدمن') }}" aria-label="{{ __('لوحة الأدمن') }}" data-admin-link class="{{ str_starts_with($cur, 'admin') ? 'on' : '' }}"><x-icon name="shield"/></a>
    @endif
</nav>
<div id="toasts"></div>
@include('partials.realtime')
{{-- Calling: the page hands the browser the routes and its own id, and the
     script does the rest. Guests get nothing to load. --}}
@auth
<script>
window.wasalMeId = @json(auth()->id());
window.wasalMeAvatar = @json(auth()->user()->avatarUrl());
window.wasalCallRoutes = {
    ice: @json(route('calls.ice')),
    pending: @json(route('calls.pending')),
    start: @json(route('calls.start')),
    answer: @json(route('calls.answer', ['call' => '__ID__'])),
    decline: @json(route('calls.decline', ['call' => '__ID__'])),
    iceFor: @json(route('calls.ice.post', ['call' => '__ID__'])),
    end: @json(route('calls.end', ['call' => '__ID__'])),
};
window.wasalCallText = {
    incomingAudio: @json(__('مكالمة صوتية واردة')),
    incomingVideo: @json(__('مكالمة فيديو واردة')),
    calling: @json(__('بيتصل...')),
    connecting: @json(__('بيوصل...')),
    inCall: @json(__('المكالمة شغالة')),
    ended: @json(__('المكالمة خلصت')),
    declined: @json(__('رفض المكالمة')),
    failed: @json(__('المكالمة اتعطلت')),
    accept: @json(__('رد')),
    decline: @json(__('ارفض')),
    hangup: @json(__('اقفل')),
    mute: @json(__('كتم الصوت')),
    unmute: @json(__('شغّل الصوت')),
    camOff: @json(__('اقفل الكاميرا')),
    camOn: @json(__('شغّل الكاميرا')),
    noMedia: @json(__('المتصفح مش قادر يوصل للمايك أو الكاميرا')),
};
</script>
<script src="{{ asset('js/call.js') }}?v={{ @filemtime(public_path('js/call.js')) }}"></script>
@endauth
@else
    {{-- A guest is reading a shared post or profile. They get the page itself,
         the way in, and nothing that would need an account. --}}
    <a href="{{ route('login') }}" class="app-top-brand fixed top-4 {{ $isAr ? 'right-4' : 'left-4' }} flex items-center gap-2 z-50">
        <span class="grad w-9 h-9 md:w-10 md:h-10 rounded-2xl flex items-center justify-center"><x-icon name="chat" :size="22"/></span>
        <span class="text-xl md:text-2xl font-bold grad-text">{{ __('وصال') }}</span>
    </a>
    <div class="fixed top-4 {{ $isAr ? 'left-4' : 'right-4' }} z-50 glass pill" style="padding:5px">
        <button type="button" onclick="toggleTheme()" aria-label="theme"><x-icon name="moon" class="theme-moon"/><x-icon name="sun" class="theme-sun" style="display:none"/></button>
        <a href="{{ route('lang.switch', $isAr ? 'en' : 'ar') }}" title="{{ $isAr ? 'English' : 'عربي' }}"><x-icon name="globe" :size="20"/></a>
        <a href="{{ route('login') }}" class="btn" style="padding:6px 14px">{{ __('دخول') }}</a>
        <a href="{{ route('register') }}" class="btn" style="padding:6px 14px">{{ __('انضم') }}</a>
    </div>
    <main class="w-full pt-20">
        @include('partials.flash')
        {{-- One readable column: the signed-in layout gets its width from the
             three-column grid, a guest page has to bring its own. --}}
        <div class="max-w-2xl mx-auto px-3">
            <div class="mb-4 glass p-4 flex flex-col sm:flex-row items-center justify-between gap-3">
                <div class="text-sm">{{ __('بتشوف وصال من غير حساب. اعمل حسابك عشان تعمل لايك وتعلّق وتنشر.') }}</div>
                <a href="{{ route('register') }}" class="btn shrink-0">{{ __('اعمل حساب') }}</a>
            </div>
            @yield('content')
        </div>
    </main>
@endauth
<script>
function syncThemeIcons(){const l=document.documentElement.dataset.theme==='light';document.querySelectorAll('.theme-moon').forEach(e=>e.style.display=l?'none':'');document.querySelectorAll('.theme-sun').forEach(e=>e.style.display=l?'':'none');}
function toggleTheme(){const n=document.documentElement.dataset.theme==='light'?'dark':'light';document.documentElement.dataset.theme=n;localStorage.setItem('theme',n);syncThemeIcons();}
syncThemeIcons();
// Styled dialog instead of the browser's confirm(): resolves with the chosen
// action's value, or null when dismissed. actions: [{label, value, kind}]
window.wasalDialog = function (opts) {
    return new Promise(function (resolve) {
        const wrap = document.createElement('div');
        wrap.className = 'wd-backdrop' + (opts.sheet ? '' : ' center');
        const sheet = document.createElement('div');
        sheet.className = 'wd-sheet';
        sheet.setAttribute('role', 'dialog');
        sheet.setAttribute('aria-modal', 'true');
        function close(v) { document.removeEventListener('keydown', onKey); wrap.remove(); resolve(v); }
        function onKey(e) { if (e.key === 'Escape') close(null); }
        if (opts.title) { const t = document.createElement('div'); t.className = 'wd-title'; t.textContent = opts.title; sheet.appendChild(t); }
        if (opts.text) { const t = document.createElement('div'); t.className = 'wd-text'; t.textContent = opts.text; sheet.appendChild(t); }
        if (opts.build) opts.build(sheet, close);
        const acts = document.createElement('div');
        acts.className = 'wd-actions';
        (opts.actions || []).forEach(function (a) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'wd-btn ' + (a.kind || '');
            b.textContent = a.label;
            b.addEventListener('click', function () { close(a.value); });
            acts.appendChild(b);
        });
        if (acts.children.length) sheet.appendChild(acts);
        wrap.appendChild(sheet);
        wrap.addEventListener('click', function (e) { if (e.target === wrap) close(null); });
        document.addEventListener('keydown', onKey);
        document.body.appendChild(wrap);
        const first = sheet.querySelector('.wd-btn.danger, .wd-btn.primary, .wd-btn');
        if (first && ! opts.build) first.focus();
    });
};

// Any form marked data-confirm asks first. Capture phase, so it runs before
// the in-place handlers below; once confirmed it submits again untouched.
// Post menu: copy the link, save the post, or close. Also opens on a long
// press so a phone does not need the small button.
function openPostMenu(btn) {
    if (document.getElementById('post-menu')) return;

    const wrap = document.createElement('div');
    wrap.className = 'wd-backdrop';
    wrap.id = 'post-menu';
    const sheet = document.createElement('div');
    sheet.className = 'wd-sheet';

    const h = document.createElement('div');
    h.className = 'font-bold';
    h.style.cssText = 'margin:0 4px 10px';
    h.textContent = btn.dataset.author || @json(__('خيارات'));

    const mk = function (label, primary) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'wd-btn' + (primary ? ' primary' : '');
        b.style.cssText = 'width:100%;margin-top:8px';
        b.textContent = label;
        return b;
    };

    const copy = mk(@json(__('انسخ لينك البوست')), false);
    const report = btn.dataset.reportUrl ? mk(@json(__('إبلاغ عن البوست')), false) : null;
    if (report) report.style.color = '#fb7185';
    const pin = btn.dataset.pinUrl ? mk(btn.dataset.pinned === '1' ? @json(__('إلغاء التثبيت')) : @json(__('تثبيت في البروفايل')), false) : null;
    const save = mk(btn.dataset.saved === '1' ? @json(__('شيله من المحفوظات')) : @json(__('حفظ البوست')), false);
    const close = mk(@json(__('إلغاء')), true);

    const url = new URL(btn.dataset.postUrl, location.origin).href;

    copy.addEventListener('click', async function () {
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(url);
            } else {
                const ta = document.createElement('textarea');
                ta.value = url;
                ta.style.cssText = 'position:fixed;opacity:0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }
            wasalToast(@json(__('اتنسخ اللينك ✅')));
        } catch (err) {
            wasalToast(@json(__('مش قادر أنسخ اللينك.')));
        }
        wrap.remove();
    });

    save.addEventListener('click', async function () {
        save.disabled = true;
        try {
            const res = await fetch(btn.dataset.saveUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            if (! res.ok) throw new Error('bad');
            const data = await res.json();
            btn.dataset.saved = data.saved ? '1' : '0';
            wasalToast(data.message);
        } catch (err) {
            wasalToast(@json(__('مش قادر أحفظ دلوقتي.')));
        }
        wrap.remove();
    });

    close.addEventListener('click', function () { wrap.remove(); });
    wrap.addEventListener('click', function (e) { if (e.target === wrap) wrap.remove(); });

    sheet.appendChild(h);
    sheet.appendChild(copy);
    sheet.appendChild(save);
    if (pin) {
        pin.addEventListener('click', async function () {
            pin.disabled = true;
            try {
                const res = await fetch(btn.dataset.pinUrl, {method: 'POST', headers: {
                    'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '',
                    'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
                if (! res.ok) throw new Error('bad');
                const data = await res.json();
                wasalToast(data.message);
                setTimeout(function () { location.reload(); }, 700);
            } catch (err) {
                wasalToast(@json(__('مش قادر أثبّت دلوقتي.')));
            }
            wrap.remove();
        });
        sheet.appendChild(pin);
    }
    if (report) {
        report.addEventListener('click', function () { wrap.remove(); openReportSheet(btn.dataset.reportUrl); });
        sheet.appendChild(report);
    }
    sheet.appendChild(close);
    wrap.appendChild(sheet);
    document.body.appendChild(wrap);
}

// Reporting: pick a reason (and add details if wanted), sent in the background. Asking twice is refused.
const REPORT_REASONS = @json(collect(\App\Models\Report::CATEGORIES)->map(fn ($l) => __($l)));
function openReportSheet(url) {
    if (document.getElementById('report-sheet')) return;
    const wrap = document.createElement('div');
    wrap.className = 'wd-backdrop';
    wrap.id = 'report-sheet';
    const sheet = document.createElement('div');
    sheet.className = 'wd-sheet';
    sheet.style.maxHeight = '85vh';
    sheet.style.overflowY = 'auto';

    const h = document.createElement('div');
    h.className = 'font-bold';
    h.style.cssText = 'margin:0 4px 6px';
    h.textContent = @json(__('إبلاغ: إيه المشكلة؟'));
    sheet.appendChild(h);

    let chosen = '';
    const list = document.createElement('div');
    Object.keys(REPORT_REASONS).forEach(function (key) {
        const b = document.createElement('button');
        b.type = 'button';
        b.dataset.reason = key;
        b.className = 'wd-btn';
        b.style.cssText = 'width:100%;margin-top:6px;text-align:start';
        b.textContent = REPORT_REASONS[key];
        b.addEventListener('click', function () {
            chosen = key;
            list.querySelectorAll('button').forEach(function (x) { x.classList.toggle('primary', x === b); });
        });
        list.appendChild(b);
    });
    sheet.appendChild(list);

    const ta = document.createElement('textarea');
    ta.placeholder = @json(__('تفاصيل إضافية (اختياري)'));
    ta.maxLength = 1000;
    ta.rows = 2;
    ta.style.cssText = 'width:100%;margin-top:10px;background:var(--soft);border:1px solid var(--line);border-radius:14px;padding:10px 12px;color:var(--text)';
    sheet.appendChild(ta);

    const send = document.createElement('button');
    send.type = 'button';
    send.className = 'wd-btn primary';
    send.style.cssText = 'width:100%;margin-top:10px';
    send.textContent = @json(__('ابعت البلاغ'));
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'wd-btn';
    cancel.style.cssText = 'width:100%;margin-top:6px';
    cancel.textContent = @json(__('إلغاء'));

    cancel.addEventListener('click', function () { wrap.remove(); });
    wrap.addEventListener('click', function (e) { if (e.target === wrap) wrap.remove(); });

    send.addEventListener('click', async function () {
        if (! chosen && ! ta.value.trim()) { wasalToast(@json(__('اختار سبب الأول.'))); return; }
        send.disabled = true;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({category: chosen || null, reason: ta.value.trim() || null}),
            });
            const data = await res.json().catch(function () { return {}; });
            wasalToast(data.message || (res.ok ? @json(__('وصل البلاغ، هنراجعه. ✅')) : @json(__('مش قادر أبعت البلاغ.'))));
            if (res.ok || res.status === 409) wrap.remove(); else send.disabled = false;
        } catch (err) {
            wasalToast(@json(__('مش قادر أبعت البلاغ.')));
            send.disabled = false;
        }
    });

    sheet.appendChild(send);
    sheet.appendChild(cancel);
    wrap.appendChild(sheet);
    document.body.appendChild(wrap);
}

document.addEventListener('click', function (e) {
    const rb = e.target.closest('[data-report-open]');
    if (rb) { e.preventDefault(); openReportSheet(rb.dataset.reportUrl); return; }
});

document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-post-menu]');
    if (! btn) return;
    e.preventDefault();
    openPostMenu(btn);
});

// Long press anywhere on a post opens the same menu.
let pressTimer = null;
function stopPress() { if (pressTimer) { clearTimeout(pressTimer); pressTimer = null; } }
document.addEventListener('pointerdown', function (e) {
    const art = e.target.closest('article[data-post-id]');
    if (! art || e.target.closest('a, button, input, textarea, select, form')) return;
    stopPress();
    pressTimer = setTimeout(function () {
        pressTimer = null;
        const b = art.querySelector('[data-post-menu]');
        if (b) openPostMenu(b);
    }, 550);
});
['pointerup', 'pointercancel', 'pointermove', 'scroll'].forEach(function (ev) {
    document.addEventListener(ev, stopPress, true);
});

document.addEventListener('submit', async function (e) {
    const f = e.target;
    if (! f.matches || ! f.matches('form[data-confirm]') || f.dataset.confirmed) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const ok = await window.wasalDialog({
        title: f.dataset.confirm,
        text: f.dataset.confirmText || '',
        actions: [
            {label: f.dataset.confirmYes || @json(__('امسح')), value: true, kind: 'danger'},
            {label: @json(__('إلغاء')), value: false},
        ],
    });
    if (! ok) return;
    f.dataset.confirmed = '1';
    if (f.requestSubmit) f.requestSubmit(); else f.submit();
    setTimeout(function () { delete f.dataset.confirmed; }, 1500);
}, true);

// Nav-bar search: type and people, hashtags and posts appear as you go.
window.openSearch = function () {
    if (document.getElementById('nav-search')) return;
    const wrap = document.createElement('div');
    wrap.id = 'nav-search';
    wrap.className = 'wd-backdrop';
    wrap.style.alignItems = 'flex-start';
    wrap.style.paddingTop = '72px';
    const sheet = document.createElement('div');
    sheet.className = 'wd-sheet';
    sheet.style.width = 'min(560px,100%)';
    const form = document.createElement('form');
    form.method = 'GET';
    form.action = @json(route('search'));
    form.className = 'field-wrap';
    form.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>';
    const input = document.createElement('input');
    input.name = 'q';
    input.className = 'field';
    input.autocomplete = 'off';
    input.placeholder = @json(__('دوّر على ناس، هاشتاجات، بوستات...'));
    form.appendChild(input);
    const out = document.createElement('div');
    out.style.marginTop = '10px';
    sheet.appendChild(form);
    sheet.appendChild(out);
    wrap.appendChild(sheet);
    function close() { document.removeEventListener('keydown', onKey); wrap.remove(); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    document.addEventListener('keydown', onKey);
    wrap.addEventListener('click', function (e) { if (e.target === wrap) close(); });
    document.body.appendChild(wrap);
    input.focus();

    const L = {people: @json(__('ناس')), tags: @json(__('هاشتاجات')), posts: @json(__('بوستات')), none: @json(__('مفيش نتيجة.')), all: @json(__('كل النتائج'))};
    function head(t) { const h = document.createElement('div'); h.className = 'muted text-xs font-bold'; h.style.margin = '10px 4px 4px'; h.textContent = t; return h; }
    function row(href, left, title, sub) {
        const a = document.createElement('a');
        a.href = href;
        a.className = 'flex items-center gap-3';
        a.style.cssText = 'padding:8px 6px;border-radius:14px;min-height:44px';
        if (left) a.appendChild(left);
        const box = document.createElement('div');
        box.style.minWidth = '0';
        const t = document.createElement('div'); t.className = 'font-bold truncate'; t.textContent = title; box.appendChild(t);
        if (sub) { const s = document.createElement('div'); s.className = 'muted text-xs truncate'; s.textContent = sub; box.appendChild(s); }
        a.appendChild(box);
        return a;
    }
    let timer = null, seq = 0;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        const q = input.value.trim();
        if (! q) { out.textContent = ''; return; }
        timer = setTimeout(async function () {
            const mine = ++seq;
            try {
                const res = await fetch(@json(route('search.suggest')) + '?q=' + encodeURIComponent(q), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
                if (! res.ok || mine !== seq) return;
                const d = await res.json();
                out.textContent = '';
                if (d.users.length) {
                    out.appendChild(head(L.people));
                    d.users.forEach(function (u) {
                        const img = document.createElement('img'); img.src = u.avatar; img.className = 'rounded-full object-cover'; img.style.cssText = 'width:36px;height:36px;flex:none'; img.alt = '';
                        out.appendChild(row(u.url, img, u.name, '@' + u.username));
                    });
                }
                if (d.hashtags.length) {
                    out.appendChild(head(L.tags));
                    d.hashtags.forEach(function (h) {
                        const ic = document.createElement('div'); ic.textContent = '#'; ic.className = 'grad'; ic.style.cssText = 'width:36px;height:36px;flex:none;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700';
                        out.appendChild(row(h.url, ic, '#' + h.name, h.count + ' ' + L.posts));
                    });
                }
                if (d.posts.length) {
                    out.appendChild(head(L.posts));
                    d.posts.forEach(function (p) { out.appendChild(row(p.url, null, p.text, p.by)); });
                }
                if (! d.users.length && ! d.hashtags.length && ! d.posts.length) {
                    const n = document.createElement('div'); n.className = 'muted text-center'; n.style.padding = '16px'; n.textContent = L.none; out.appendChild(n);
                }
                const all = document.createElement('a');
                all.href = form.action + '?q=' + encodeURIComponent(q);
                all.className = 'wd-btn primary'; all.style.marginTop = '10px'; all.textContent = L.all;
                out.appendChild(all);
            } catch (e) {}
        }, 220);
    });
};

// Small actions (like, repost, comment) post in the background and update the
// page in place: nothing here reloads the page.
function ajaxPost(form) {
    return fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
    });
}

function setCount(node, value) {
    if (node && typeof value === 'number') node.textContent = value;
}

// Voice comments: tap the microphone in a comment box to record, tap again to
// stop, and the recording posts itself the same way a text comment does.
let commentRec = null;
let commentChunks = [];
let commentStream = null;
let commentForm = null;

if (window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
    document.querySelectorAll('[data-mic]').forEach(function (b) { b.style.display = ''; });
}

document.addEventListener('click', async function (e) {
    const mic = e.target.closest('[data-mic]');
    if (! mic) return;

    const form = mic.closest('form[data-comment]');
    if (! form) return;

    if (commentRec && commentRec.state === 'recording' && commentForm === form) {
        commentRec.stop();
        return;
    }

    try {
        commentStream = await navigator.mediaDevices.getUserMedia({audio: true});
        commentForm = form;
        commentChunks = [];
        commentRec = new MediaRecorder(commentStream);

        commentRec.ondataavailable = function (ev) { if (ev.data.size) commentChunks.push(ev.data); };

        commentRec.onstop = async function () {
            commentStream.getTracks().forEach(function (t) { t.stop(); });
            mic.classList.remove('rec');

            const data = new FormData(form);
            data.set('audio', new Blob(commentChunks, {type: commentRec.mimeType || 'audio/webm'}), 'voice.webm');

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: data,
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                });

                if (res.ok) {
                    const payload = await res.json();
                    form.insertAdjacentHTML('beforebegin', payload.html);
                    const article = form.closest('article');
                    setCount(article && article.querySelector('.ccount'), payload.count);
                } else {
                    form.submit();
                }
            } catch (err) {
                form.submit();
            }
        };

        commentRec.start();
        mic.classList.add('rec');
    } catch (err) {
        alert(@json(__('مش قادر أوصل للمايك.')));
    }
});

const FOLLOW_ON = @json(__('متابعة'));
const FOLLOW_OFF = @json(__('إلغاء المتابعة'));
const FOLLOW_REQUESTED = @json(__('طلب مرسل'));
const SVG_CLOCK = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg>';
const BLOCK_ON = @json(__('بلوك'));
const BLOCK_OFF = @json(__('إلغاء الحظر'));
const SVG_BAN = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/></svg>';
const SVG_CHECK = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>';

// Optional caption before a repost. Resolves to the text, '' for none, null when cancelled.
function repostDialog() {
    return new Promise(function (resolve) {
        if (document.getElementById('repost-sheet')) return resolve(null);
        const wrap = document.createElement('div');
        wrap.id = 'repost-sheet';
        wrap.className = 'wd-backdrop';
        const sheet = document.createElement('div');
        sheet.className = 'wd-sheet';
        const h = document.createElement('div');
        h.className = 'font-bold';
        h.style.margin = '0 4px 10px';
        h.textContent = @json(__('تعمل ريبوست؟'));
        const ta = document.createElement('textarea');
        ta.rows = 3;
        ta.placeholder = @json(__('تحب تضيف تعليق؟ (اختياري)'));
        ta.style.cssText = 'width:100%;border-radius:16px;padding:12px;resize:none';
        ta.maxLength = 500;
        const acts = document.createElement('div');
        acts.style.cssText = 'display:flex;gap:8px;margin-top:10px';
        const go = document.createElement('button');
        go.type = 'button';
        go.className = 'wd-btn primary';
        go.style.flex = '1';
        go.textContent = @json(__('ريبوست'));
        const no = document.createElement('button');
        no.type = 'button';
        no.className = 'wd-btn';
        no.style.flex = '1';
        no.textContent = @json(__('إلغاء'));
        acts.appendChild(go);
        acts.appendChild(no);
        sheet.appendChild(h);
        sheet.appendChild(ta);
        sheet.appendChild(acts);
        wrap.appendChild(sheet);
        document.body.appendChild(wrap);
        ta.focus();
        function done(value) {
            wrap.remove();
            document.removeEventListener('keydown', onKey);
            resolve(value);
        }
        function onKey(e) { if (e.key === 'Escape') done(null); }
        document.addEventListener('keydown', onKey);
        wrap.addEventListener('click', function (e) { if (e.target === wrap) done(null); });
        go.addEventListener('click', function () { done(ta.value.trim()); });
        no.addEventListener('click', function () { done(null); });
    });
}

// Small confirmation pill, used by the in-place actions.
function wasalToast(msg) {
    const host = document.getElementById('toasts');
    if (! host || ! msg) return;
    const el = document.createElement('div');
    el.className = 'glass';
    el.style.cssText = 'position:fixed;bottom:84px;inset-inline-start:16px;z-index:60;padding:10px 16px;border-radius:16px;font-size:14px;font-weight:600';
    el.textContent = msg;
    host.appendChild(el);
    setTimeout(function () { el.remove(); }, 2600);
}

// Share a post: the phone's own sheet when it has one, otherwise the link lands
// on the clipboard with a small confirmation.
function wasalSharePost(url, title) {
    const copied = function () {
        wasalToast(@json(__('اتنسخ اللينك ✅')));
    };
    const copyIt = function () {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(copied).catch(function () {
                wasalToast(@json(__('مش قادر أنسخ اللينك.')));
            });
            return;
        }
        const ta = document.createElement('textarea');
        ta.value = url;
        ta.style.cssText = 'position:fixed;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); copied(); }
        catch (e) { wasalToast(@json(__('مش قادر أنسخ اللينك.'))); }
        ta.remove();
    };
    if (navigator.share) {
        navigator.share({ title: title || document.title, url: url }).catch(function (e) {
            if (e && e.name === 'AbortError') return;
            copyIt();
        });
        return;
    }
    copyIt();
}

// Edit your own comment in place: the text turns into a box, Enter saves, Esc cancels.
document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-comment-edit]');
    if (! btn) return;
    const row = btn.closest('[data-comment-id]');
    const textEl = row && row.querySelector('[data-comment-text]');
    if (! textEl || row.querySelector('[data-comment-editor]')) return;

    const input = document.createElement('input');
    input.setAttribute('data-comment-editor', '');
    input.maxLength = 1000;
    input.value = btn.dataset.body;
    input.className = 'text-sm';
    input.style.cssText = 'width:100%;border-radius:999px;margin-top:4px';
    const old = textEl.innerHTML;
    textEl.style.display = 'none';
    textEl.after(input);
    input.focus();

    const close = function () { input.remove(); textEl.style.display = ''; };
    const save = async function () {
        const v = input.value.trim();
        if (! v || v === btn.dataset.body) { close(); return; }
        input.disabled = true;
        try {
            const res = await fetch(btn.dataset.url, {method: 'PUT', headers: {
                'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '',
                'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json'},
                body: JSON.stringify({body: v})});
            if (! res.ok) throw new Error('bad');
            const data = await res.json();
            textEl.innerHTML = data.html;
            btn.dataset.body = data.body;
            const mark = row.querySelector('[data-edited-mark]');
            if (mark) mark.textContent = ' · ' + @json(__('معدّل'));
            wasalToast(data.message);
            close();
        } catch (err) {
            textEl.innerHTML = old;
            wasalToast(@json(__('مش قادر أحفظ التعديل.')));
            close();
        }
    };
    input.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); save(); }
        if (ev.key === 'Escape') close();
    });
});

// "رد": open the reply box under the top comment, naming the person when answering a reply.
document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-reply-btn]');
    if (! btn) return;
    const wrap = btn.closest('[data-comment-id]');
    const form = wrap && wrap.querySelector(':scope > [data-replies] > [data-reply-form]');
    if (! form) return;
    form.hidden = false;
    const input = form.querySelector('[name=body]');
    if (btn.dataset.mention && ! input.value.trim()) input.value = '@' + btn.dataset.mention + ' ';
    input.focus();
});

document.addEventListener('submit', async function (e) {
    const f = e.target;
    const d = f.dataset;
    if (d.like === undefined && d.repost === undefined && d.comment === undefined && d.commentDelete === undefined && d.follow === undefined && d.pageFollow === undefined && d.block === undefined && d.listToggle === undefined && d.storyDelete === undefined && d.reportReview === undefined) return;

    e.preventDefault();

    // A page's follow button is one control with two states, and the count on
    // the page moves with it without a reload.
    if (d.pageFollow !== undefined) {
        const btn = f.querySelector('button');
        try {
            const res = await ajaxPost(f);
            const type = res.headers.get('content-type') || '';
            if (res.ok && type.includes('json')) {
                const data = await res.json();
                if (btn) {
                    const on = !! data.following;
                    btn.dataset.following = on ? '1' : '0';
                    btn.textContent = on ? btn.dataset.onText : btn.dataset.offText;
                    btn.className = on ? btn.dataset.onClass : btn.dataset.offClass;
                    btn.style.padding = '.5rem 1.1rem';
                }
                setCount(document.getElementById('page-followers'), data.count);
                wasalToast(data.message);
            } else {
                f.submit();
            }
        } catch (err) { f.submit(); }
        return;
    }

    if (d.listToggle !== undefined) {
        const btn = f.querySelector('button');
        try {
            const res = await ajaxPost(f);
            const type = res.headers.get('content-type') || '';
            if (res.ok && type.includes('json')) {
                const data = await res.json();
                if (btn) {
                    // Close friends / hidden: the same button flips on and off.
                    if (! btn.dataset.offTitle) btn.dataset.offTitle = btn.title;
                    btn.classList.toggle('on', !! data.on);
                    btn.title = data.on ? (btn.dataset.onTitle || btn.dataset.offTitle) : btn.dataset.offTitle;
                }
                wasalToast(data.message);
            } else {
                f.submit();
            }
        } catch (err) { f.submit(); }
        return;
    }

    if (d.block !== undefined) {
        const btn = f.querySelector('button');
        try {
            const res = await ajaxPost(f);
            const type = res.headers.get('content-type') || '';
            if (res.ok && type.includes('json')) {
                const data = await res.json();
                const row = f.closest('[data-block-row]');
                if (row) {
                    // Settings list: the row goes away, the empty state comes back.
                    row.remove();
                    if (! document.querySelector('#blocked [data-block-row]')) {
                        const empty = document.getElementById('blocked-empty');
                        if (empty) empty.classList.remove('hidden');
                    }
                } else if (btn) {
                    btn.classList.toggle('on', !! data.blocked);
                    btn.style.color = data.blocked ? '' : '#fb7185';
                    btn.title = data.blocked ? BLOCK_OFF : BLOCK_ON;
                    btn.innerHTML = data.blocked ? SVG_CHECK : SVG_BAN;
                }
                wasalToast(data.message);
            } else {
                f.submit();
            }
        } catch (err) { f.submit(); }
        return;
    }

    if (d.follow !== undefined) {
        const btn = f.querySelector('button');
        try {
            const res = await ajaxPost(f);
            const type = res.headers.get('content-type') || '';

            // The server answers with a page when it refuses the follow (blocked,
            // for example). Show it instead of doing nothing.
            if (res.ok && ! type.includes('json')) {
                f.submit();
                return;
            }

            if (res.ok) {
                const data = await res.json();
                if (data.state === 'requested') {
                    // A private account: the follow waits for their yes.
                    btn.classList.remove('grad');
                    if (btn.dataset.icon !== undefined) {
                        btn.innerHTML = SVG_CLOCK;
                    } else {
                        btn.textContent = FOLLOW_REQUESTED;
                    }
                    wasalToast(FOLLOW_REQUESTED);
                } else if (typeof data.following === 'boolean') {
                    btn.classList.toggle('grad', data.following);
                    if (btn.dataset.icon !== undefined) {
                        btn.innerHTML = data.following
                            ? '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>'
                            : '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>';
                    } else {
                        btn.textContent = data.following ? FOLLOW_OFF : FOLLOW_ON;
                    }
                }
            } else if (res.status === 422) {
                const data = await res.json().catch(() => ({}));
                if (data.message) alert(data.message);
            }
        } catch (err) {}
        return;
    }

    if (d.like !== undefined) {
        const btn = f.querySelector('button');
        const count = btn.querySelector('.count');
        const on = btn.classList.toggle('on');
        setCount(count, Math.max(0, parseInt(count.textContent || '0', 10) + (on ? 1 : -1)));
        const svg = btn.querySelector('svg');
        if (svg) { svg.classList.remove('pop'); void svg.offsetWidth; svg.classList.add('pop'); }
        try {
            const res = await ajaxPost(f);
            if (res.ok) {
                const data = await res.json();
                if (typeof data.liked === 'boolean') btn.classList.toggle('on', data.liked);
                setCount(count, data.count);
            }
        } catch (err) {}
        return;
    }

    if (d.repost !== undefined) {
        const btn = f.querySelector('button');

        // A fresh repost asks for an optional caption first (quote-repost).
        if (d.repostCaption === '1' && ! f.dataset.captionDone) {
            const caption = await repostDialog();
            if (caption === null) return;               // cancelled
            f.querySelector('[name=body]').value = caption;
            f.dataset.captionDone = '1';
        }

        try {
            const res = await ajaxPost(f);
            if (res.ok) {
                const data = await res.json();
                if (typeof data.reposted === 'boolean') {
                    btn.classList.toggle('on', data.reposted);
                    f.dataset.repostCaption = data.reposted ? '0' : '1';
                    f.title = data.reposted ? @json(__('إلغاء الريبوست')) : @json(__('ريبوست'));
                }
                setCount(btn.querySelector('.count'), data.count);
                wasalToast(data.message || (data.reposted ? @json(__('تمت إعادة النشر 🔁')) : @json(__('شيلت الريبوست.'))));
            } else if (res.status === 422) {
                const data = await res.json().catch(() => ({}));
                if (data.message) wasalToast(data.message);
            }
        } catch (err) {}
        return;
    }

    if (d.comment !== undefined) {
        const input = f.querySelector('[name=body]');
        if (! input.value.trim()) return;
        const isReplyForm = d.replyForm !== undefined;
        try {
            const res = await ajaxPost(f);
            if (res.ok) {
                const data = await res.json();
                f.insertAdjacentHTML('beforebegin', data.html);
                input.value = '';
                if (isReplyForm) f.hidden = true;
                const article = f.closest('article');
                setCount(article && article.querySelector('.ccount'), data.count);
            } else {
                f.submit();                     // never lose what was typed
                return;
            }
        } catch (err) {
            f.submit();
            return;
        }
        input.focus();
        return;
    }

    if (d.reportReview !== undefined) {
        const card = f.closest('[data-report]');
        const btn = f.querySelector('button');
        try {
            const res = await ajaxPost(f);
            if (res.ok) {
                const data = await res.json();
                card.classList.toggle('opacity-70', data.reviewed);
                btn.classList.toggle('grad', ! data.reviewed);
                btn.style.color = data.reviewed ? '' : 'var(--onacc)';
                btn.innerHTML = data.reviewed
                    ? '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m17 2 4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="m7 22-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/></svg> ' + @json(__('رجّعه للانتظار'))
                    : '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg> ' + @json(__('علّم كمراجَع'));
            }
        } catch (err) {}
        return;
    }

    if (d.storyDelete !== undefined) {
        const card = f.closest('article');
        try {
            const res = await ajaxPost(f);
            if (res.ok || res.redirected) {
                if (card) card.remove();
                if (! document.querySelector('[data-story-delete]')) location.reload();
            }
        } catch (err) {}
        return;
    }

    if (d.commentDelete !== undefined) {
        const row = f.closest('[data-comment-id]');
        const article = f.closest('article');       // read before the row leaves the page
        try {
            const res = await ajaxPost(f);
            if (res.ok) {
                const data = await res.json();
                if (row) row.remove();
                setCount(article && article.querySelector('.ccount'), data.count);
            } else {
                f.submit();
            }
        } catch (err) {
            f.submit();
        }
    }
});

// Tap a photo to see it full screen; tap anywhere or press Esc to close.
(function () {
    const overlay = document.createElement('div');
    overlay.id = 'lightbox';
    overlay.style.cssText = 'position:fixed;inset:0;z-index:200;display:none;align-items:center;justify-content:center;background:rgba(4,6,20,.92);backdrop-filter:blur(6px);padding:16px;cursor:zoom-out';
    overlay.innerHTML = '<img alt="" style="max-width:100%;max-height:100%;border-radius:16px;box-shadow:0 30px 80px -20px rgba(0,0,0,.8)">' +
        '<button aria-label="close" style="position:absolute;top:16px;inset-inline-end:16px;width:44px;height:44px;border-radius:999px;background:rgba(255,255,255,.14);color:#fff;font-size:22px;line-height:1;border:0;cursor:pointer">&times;</button>';
    document.body.appendChild(overlay);

    function close() {
        overlay.style.display = 'none';
        document.body.style.overflow = '';
    }

    function open(src) {
        overlay.querySelector('img').src = src;
        overlay.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    overlay.addEventListener('click', close);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') close();
    });

    document.addEventListener('click', (e) => {
        const img = e.target.closest('img.postimg, [data-lightbox] img, img[data-lightbox]');
        if (! img || ! img.src) return;
        e.preventDefault();
        open(img.dataset.full || img.src);
    });
})();
</script>
<script>
// A same-origin page is fetched as soon as its link is hovered or touched, so the
// next page is already warm. Nothing is swapped and the browser still navigates;
// this only takes the waiting out of the tap.
(function () {
    if (! window.fetch || ! document.head) return;
    const seen = Object.create(null);
    let count = 0;

    function warm(href) {
        if (! href || count > 40 || seen[href]) return;
        if (href.indexOf(location.origin) !== 0) return;
        if (href === location.href) return;
        if (/\.(png|jpe?g|webp|gif|svg|mp4|webm|pdf|zip)$/i.test(href)) return;
        seen[href] = 1;
        count++;
        const l = document.createElement('link');
        l.rel = 'prefetch';
        l.href = href;
        l.as = 'document';
        document.head.appendChild(l);
    }

    function from(e) {
        const a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (! a || a.target === '_blank' || a.hasAttribute('download')) return;
        warm(a.href);
    }

    document.addEventListener('pointerover', from, {passive: true});
    document.addEventListener('touchstart', from, {passive: true});
})();
</script>
<script>
// Type @ and pick a person. The handle has to be exact, so the box offers the
// names instead of making people guess: a mention that points nowhere is worse
// than no mention at all.
(function () {
    let pop = null, box = null, people = [], cursor = 0, timer = null;

    function token(el) {
        const pos = el.selectionStart;
        const before = el.value.slice(0, pos);
        const hit = before.match(/(?:^|\s)@([A-Za-z0-9_-]{1,30})$/);
        return hit ? { q: hit[1], start: pos - hit[1].length - 1 } : null;
    }

    function close() {
        if (pop) pop.remove();
        pop = null; box = null; people = []; cursor = 0;
    }

    function place() {
        if (! pop || ! box) return;
        const r = box.getBoundingClientRect();
        pop.style.insetInlineStart = (r.left + window.scrollX) + 'px';
        pop.style.top = (r.bottom + window.scrollY + 6) + 'px';
        pop.style.width = Math.min(Math.max(r.width, 240), 320) + 'px';
    }

    function paint() {
        if (! pop) return;
        pop.textContent = '';
        people.forEach((u, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = i === cursor ? 'on' : '';
            const img = document.createElement('img');
            img.src = u.avatar; img.alt = '';
            const span = document.createElement('span');
            const name = document.createElement('b');
            name.textContent = u.name;
            const handle = document.createElement('i');
            handle.textContent = '@' + u.username;
            span.append(name, handle);
            b.append(img, span);
            b.addEventListener('mousedown', (e) => { e.preventDefault(); pick(u); });
            pop.appendChild(b);
        });
    }

    function pick(user) {
        const el = box;
        const at = token(el);
        if (! el || ! at) return close();
        const insert = '@' + user.username + ' ';
        const rest = el.value.slice(el.selectionStart);
        el.value = el.value.slice(0, at.start) + insert + rest;
        const caret = at.start + insert.length;
        el.focus();
        el.setSelectionRange(caret, caret);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        close();
    }

    function show(el) {
        const at = token(el);
        if (! at) return close();
        fetch('/search/suggest?q=' + encodeURIComponent(at.q), { headers: { Accept: 'application/json' } })
            .then((r) => r.ok ? r.json() : { users: [] })
            .then((data) => {
                const list = (data.users || []).filter((u) => u.username);
                const still = document.activeElement === el && token(el);
                if (! list.length || ! still || still.q !== at.q) { if (box === el) close(); return; }
                people = list.slice(0, 5);
                cursor = 0;
                box = el;
                if (! pop) {
                    pop = document.createElement('div');
                    pop.className = 'mpop glass';
                    document.body.appendChild(pop);
                }
                paint();
                place();
            })
            .catch(() => close());
    }

    // 'input' covers ordinary typing, 'keyup' and 'compositionend' cover Arabic
    // keyboards that only announce the word once the letters are composed.
    ['input', 'keyup', 'compositionend'].forEach((evt) => {
        document.addEventListener(evt, (e) => {
            const el = e.target;
            if (! el || ! el.matches || ! el.matches('textarea[data-mentions]')) return;
            clearTimeout(timer);
            timer = setTimeout(() => show(el), 160);
        });
    });

    document.addEventListener('keydown', (e) => {
        if (! pop || ! box) return;
        if (e.target !== box) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            cursor = (cursor + (e.key === 'ArrowDown' ? 1 : people.length - 1)) % people.length;
            paint();
        } else if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault();
            pick(people[cursor]);
        } else if (e.key === 'Escape') {
            close();
        }
    });

    document.addEventListener('click', (e) => {
        if (pop && ! pop.contains(e.target) && e.target !== box) close();
    });
    window.addEventListener('scroll', place, { passive: true });
    window.addEventListener('resize', place);
})();
</script>
@stack('scripts')
</body>
</html>
