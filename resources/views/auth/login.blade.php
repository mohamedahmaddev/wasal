@extends('layouts.app', ['title' => __('تسجيل الدخول - وصال')])

@section('content')
<div class="max-w-md mx-auto bg-white rounded-2xl shadow p-8 mt-10">
    <h1 class="text-3xl font-bold text-teal-700 text-center mb-1">{{ __('وصال') }}</h1>
    <p class="text-gray-500 text-center mb-6">{{ __('أهلاً بعودتك 👋') }}</p>

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('الإيميل أو اسم المستخدم') }}</label>
            <input name="login" value="{{ old('login') }}" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('الباسورد') }}</label>
            <input type="password" name="password" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-600">
            <input type="checkbox" name="remember" class="rounded"> {{ __('فكرني') }}
        </label>
        {{-- Anti-bot: honeypot (invisible to humans), timing token, math challenge --}}
        <div style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden" aria-hidden="true">
            <label>{{ __('موقعك الإلكتروني') }} <input name="website" value="" tabindex="-1" autocomplete="off"></label>
        </div>
        <input type="hidden" name="form_started" value="{{ $formStarted }}">
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('تحقق بشري: كام') }} {{ $captchaQuestion }} = ؟</label>
            <input name="captcha" required inputmode="numeric" pattern="[0-9]*" dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}"></div>
        <button class="w-full bg-teal-700 text-white rounded-lg py-2 font-bold hover:bg-teal-800">{{ __('دخول') }}</button>
    </form>

    <p class="text-center text-sm text-gray-500 mt-4">
        {{ __('لسه معندكش حساب؟') }} <a href="{{ route('register') }}" class="text-teal-700 font-bold">{{ __('سجّل دلوقتي') }}</a>
    </p>
    <p class="text-center mt-3">
        <a href="{{ route('lang.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" class="text-gray-400 text-sm hover:underline">{{ app()->getLocale() === 'ar' ? 'English' : 'عربي' }}</a>
    </p>
</div>
@endsection
