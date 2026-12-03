@extends('layouts.app', ['title' => __('حساب جديد - وصال')])

@section('content')
<div class="max-w-md mx-auto bg-white rounded-2xl shadow p-8 mt-10">
    <h1 class="text-3xl font-bold text-teal-700 text-center mb-1">{{ __('وصال') }}</h1>
    <p class="text-gray-500 text-center mb-6">{{ __('اعمل حسابك وابدأ التواصل') }}</p>

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('الاسم') }}</label>
            <input name="name" value="{{ old('name') }}" required class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('اسم المستخدم') }}</label>
            <input name="username" value="{{ old('username') }}" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500" placeholder="mohamed_ahmad">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('الإيميل') }}</label>
            <input type="email" name="email" value="{{ old('email') }}" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('الباسورد') }}</label>
            <input type="password" name="password" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('تأكيد الباسورد') }}</label>
            <input type="password" name="password_confirmation" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <button class="w-full bg-teal-700 text-white rounded-lg py-2 font-bold hover:bg-teal-800">{{ __('سجّل') }}</button>
    </form>

    <p class="text-center text-sm text-gray-500 mt-4">
        {{ __('عندك حساب؟') }} <a href="{{ route('login') }}" class="text-teal-700 font-bold">{{ __('ادخل من هنا') }}</a>
    </p>
    <p class="text-center mt-3">
        <a href="{{ route('lang.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" class="text-gray-400 text-sm hover:underline">{{ app()->getLocale() === 'ar' ? 'English' : 'عربي' }}</a>
    </p>
</div>
@endsection
