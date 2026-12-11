@extends('layouts.app', ['title' => __('تسجيل الدخول - وصال')])

@section('content')
<div class="min-h-screen flex items-center justify-center px-4 py-10">
<div class="glass w-full max-w-md p-8 fade-up">
    <div class="text-center mb-6">
        <span class="grad inline-flex w-16 h-16 rounded-3xl items-center justify-center mb-3"><x-icon name="chat" :size="32"/></span>
        <h1 class="text-3xl font-bold">{{ __('وصال') }}</h1>
        <p class="muted mt-1">{{ __('أهلاً بعودتك') }}</p>
    </div>

    <form method="POST" action="{{ route('login') }}" class="space-y-3">
        @csrf
        <div class="field-wrap"><x-icon name="at" :size="20"/><input name="login" value="{{ old('login') }}" required dir="ltr" placeholder="{{ __('الإيميل أو اسم المستخدم') }}" class="field"></div>
        <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password" required dir="ltr" placeholder="{{ __('الباسورد') }}" class="field"></div>
        {{-- Anti-bot: honeypot (invisible to humans), timing token, math challenge --}}
        <div style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden" aria-hidden="true">
            <label>{{ __('موقعك الإلكتروني') }} <input name="website" value="" tabindex="-1" autocomplete="off"></label>
        </div>
        <input type="hidden" name="form_started" value="{{ $formStarted }}">
        <div class="field-wrap"><x-icon name="shield" :size="20"/><input name="captcha" required inputmode="numeric" pattern="[0-9]*" dir="ltr" class="field" placeholder="{{ __('تحقق بشري: كام') }} {{ $captchaQuestion }} = {{ app()->getLocale() === 'ar' ? '؟' : '?' }}"></div>
        @if(config('services.turnstile.enabled'))
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-theme="auto"></div>
        @endif
        <label class="flex items-center gap-2 text-sm muted px-2"><input type="checkbox" name="remember" class="rounded"> {{ __('فكرني') }}</label>
        <p class="text-sm text-center"><a href="{{ route('password.request') }}" class="muted">{{ __('نسيت الباسورد؟') }}</a></p>
        <button class="btn w-full" style="padding:.95rem"><x-icon name="send" :size="20"/>{{ __('دخول') }}</button>
    </form>

    <p class="text-center text-sm muted mt-5">
        {{ __('لسه معندكش حساب؟') }} <a href="{{ route('register') }}" class="font-bold" style="color:var(--acc)">{{ __('سجّل دلوقتي') }}</a>
    </p>
    <p class="text-center text-xs muted mt-3">
        <a href="{{ route('app.download') }}" style="color:var(--acc)">{{ __('حمّل تطبيق وصال للأندرويد') }}</a>
    </p>
</div>
</div>
@endsection
