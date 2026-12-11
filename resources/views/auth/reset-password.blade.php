@extends('layouts.app', ['title' => __('باسورد جديد - وصال')])

@section('content')
<div class="min-h-screen flex items-center justify-center px-4 py-10">
<div class="glass w-full max-w-md p-8 fade-up">
    <div class="text-center mb-6">
        <span class="grad inline-flex w-16 h-16 rounded-3xl items-center justify-center mb-3"><x-icon name="lock" :size="32"/></span>
        <h1 class="text-2xl font-bold">{{ __('باسورد جديد') }}</h1>
        <p class="muted mt-1 text-sm">{{ __('اختار باسورد جديد لحسابك.') }}</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-3">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="field-wrap"><x-icon name="mail" :size="20"/><input type="email" name="email" value="{{ $email }}" required dir="ltr" placeholder="{{ __('الإيميل') }}" class="field"></div>
        <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password" required dir="ltr" placeholder="{{ __('الباسورد الجديد') }}" class="field"></div>
        <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password_confirmation" required dir="ltr" placeholder="{{ __('تأكيد الباسورد') }}" class="field"></div>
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
        <button class="btn w-full" style="padding:.95rem"><x-icon name="check" :size="20"/>{{ __('احفظ الباسورد') }}</button>
    </form>
</div>
</div>
@endsection
