@extends('layouts.app', ['title' => 'تسجيل الدخول - وصال'])

@section('content')
<div class="max-w-md mx-auto bg-white rounded-2xl shadow p-8 mt-10">
    <h1 class="text-3xl font-bold text-teal-700 text-center mb-1">وصال</h1>
    <p class="text-gray-500 text-center mb-6">أهلاً بعودتك 👋</p>

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <div>
            <label class="block text-sm text-gray-600 mb-1">الإيميل أو اسم المستخدم</label>
            <input name="login" value="{{ old('login') }}" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">الباسورد</label>
            <input type="password" name="password" required dir="ltr" class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-600">
            <input type="checkbox" name="remember" class="rounded"> فكرني
        </label>
        <button class="w-full bg-teal-700 text-white rounded-lg py-2 font-bold hover:bg-teal-800">دخول</button>
    </form>

    <p class="text-center text-sm text-gray-500 mt-4">
        لسه معندكش حساب؟ <a href="{{ route('register') }}" class="text-teal-700 font-bold">سجّل دلوقتي</a>
    </p>
</div>
@endsection
