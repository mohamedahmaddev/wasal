@extends('layouts.app', ['title' => __('لوحة الأدمن')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib grad" style="width:38px;height:38px;color:var(--onacc)"><x-icon name="shield" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('لوحة الأدمن') }}</h1>
            <p class="text-xs muted">{{ __('نظرة سريعة على وصال') }}</p>
        </div>
    </div>

    <div class="flex gap-2 flex-wrap">
        <a href="{{ route('admin.dashboard') }}" class="ab grad" style="color:var(--onacc)"><x-icon name="shield" :size="15"/>{{ __('الإحصائيات') }}</a>
        <a href="{{ route('admin.users') }}" class="ab"><x-icon name="users" :size="15"/>{{ __('المستخدمين') }}</a>
        <a href="{{ route('admin.push') }}" class="ab"><x-icon name="bell" :size="15"/>{{ __('إشعارات الموبايل') }}</a>
        <a href="{{ route('admin.posts') }}" class="ab"><x-icon name="send" :size="15"/>{{ __('البوستات') }}</a>
        <a href="{{ route('admin.reports') }}" class="ab">
            <x-icon name="flag" :size="15"/>{{ __('البلاغات') }}
            @if($stats['reports_pending'] ?? false)
                <span class="text-[11px] font-bold" style="background:var(--like);color:#fff;border-radius:999px;padding:1px 7px">{{ $stats['reports_pending'] }}</span>
            @endif
        </a>
    </div>

    <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(140px,1fr))">
        @foreach([__('المستخدمين') => $stats['users'], __('البوستات') => $stats['posts'], __('التعليقات') => $stats['comments'], __('اللايكات') => $stats['likes'], __('الستوريات') => $stats['stories'], __('الرسايل') => $stats['messages'], __('بلاغات مستنية') => $stats['reports_pending']] as $label => $value)
            <div class="glass p-4 text-center">
                <div class="text-3xl font-bold grad-text">{{ $value }}</div>
                <div class="text-xs muted mt-1">{{ $label }}</div>
            </div>
        @endforeach
        <div class="glass p-4 text-center">
            <div class="text-3xl font-bold grad-text">{{ number_format(($stats['media_bytes'] ?? 0) / 1048576, 1) }}</div>
            <div class="text-xs muted mt-1">{{ __('ميجا مرفقات') }} · {{ $stats['media_count'] ?? 0 }} {{ __('ملف') }}</div>
        </div>
    </div>

    @if(session('temp_password'))
        <div class="glass p-4" style="border:1px solid var(--acc)">
            <div class="font-bold mb-1">{{ __('باسورد مؤقت لـ') }} <span dir="ltr">{{ '@'.session('temp_user') }}</span></div>
            <div dir="ltr" style="font-family:monospace;font-size:1.05rem">{{ session('temp_password') }}</div>
            <p class="text-xs muted mt-2">{{ __('انسخه وابعته لصاحبه دلوقتي — مش هيتعرض تاني.') }}</p>
            @if(session('temp_two_factor_off'))
                <p class="text-xs mt-2" style="color:#fbbf24">{{ __('التحقق بخطوتين على الحساب ده اتقفل مع الباسورد المؤقت، عشان صاحبه يقدر يدخل. يفعّله تاني بعد ما يدخل.') }}</p>
            @endif
        </div>
    @endif

    @if($resetRequests->count())
        <div class="glass p-4">
            <h2 class="font-bold mb-1 flex items-center gap-2"><x-icon name="lock" :size="18"/>{{ __('طلبات استعادة باسورد') }}</h2>
            <p class="text-xs muted mb-3">{{ __('الموقع مش بيبعت إيميلات، فدي طلبات ناس نسيت باسوردها. اعملهم باسورد مؤقت وابعتهولهم.') }}</p>
            @foreach($resetRequests as $r)
                <div class="flex items-center gap-3 py-2">
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-semibold truncate">{{ $r->user?->name ?? __('حساب محذوف') }}</div>
                        <div class="text-xs muted truncate" dir="ltr">{{ '@'.$r->identifier }} · {{ $r->created_at->diffForHumans() }}</div>
                    </div>
                    @if($r->user)
                        <form method="POST" action="{{ route('admin.users.password', $r->user) }}">@csrf<button class="ab"><x-icon name="lock" :size="15"/>{{ __('باسورد مؤقت') }}</button></form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="glass p-4">
        <h2 class="font-bold mb-1 flex items-center gap-2"><x-icon name="settings" :size="18"/>{{ __('إعدادات الموقع') }}</h2>
        <form method="POST" action="{{ route('admin.settings') }}" class="mt-2">
            @csrf
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="members_can_open_groups" value="1" @checked(\App\Support\SiteSettings::membersCanOpenGroups())>
                {{ __('الأعضاء يقدروا يفتحوا جروباتهم وصفحاتهم لأي حد') }}
            </label>
            <p class="text-xs muted mt-1">{{ __('لما يقفل، الفتح والقفل يبقى بإيدك انت بس، وأي جروب أو صفحة بتفضل للأعضاء زي ما هي.') }}</p>

            <div class="mt-4 space-y-2">
                <label class="block text-sm font-bold">{{ __('مفاتيح Turnstile (كلاودفلير)') }}</label>
                <input type="text" name="turnstile_site_key" dir="ltr" value="{{ \App\Support\SiteSettings::text(\App\Support\SiteSettings::TURNSTILE_SITE_KEY) }}" placeholder="0x4AAAAA..." class="w-full rounded-xl px-3 py-2 text-sm" style="background:var(--surface2);color:var(--text)">
                <input type="password" name="turnstile_secret_key" dir="ltr" value="" placeholder="{{ \App\Support\SiteSettings::text(\App\Support\SiteSettings::TURNSTILE_SECRET_KEY) !== '' ? __('محفوظ — اكتب واحد جديد لو عايز تغيّره') : '0x4AAAAA...' }}" class="w-full rounded-xl px-3 py-2 text-sm" style="background:var(--surface2);color:var(--text)" autocomplete="new-password">
                <p class="text-xs muted">{{ __('حط المفتاحين هنا والتشيك بيشتغل على طول من غير ما ننشر حاجة. المفتاح السرّي مبيتعرضش بعد الحفظ.') }}</p>
            </div>

            <button class="btn mt-3" style="padding:.5rem 1.1rem"><x-icon name="check" :size="16"/>{{ __('احفظ') }}</button>
        </form>
    </div>

    <div class="glass p-4">
        <h2 class="font-bold mb-3">{{ __('أحدث المستخدمين') }}</h2>
        <div class="space-y-2">
            @foreach($latestUsers as $user)
                <div class="flex items-center gap-3">
                    <img src="{{ $user->avatarUrl() }}" class="w-9 h-9 rounded-full object-cover shrink-0" alt="">
                    <div class="flex-1 min-w-0">
                        <a href="{{ route('profile.show', $user) }}" class="text-sm font-bold" style="color:var(--text)">{{ $user->name }}</a>
                        <div class="text-xs muted" dir="ltr">{{ '@'.$user->username }}</div>
                    </div>
                    <span class="text-xs muted shrink-0">{{ $user->created_at->diffForHumans() }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
