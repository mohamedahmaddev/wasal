@extends('layouts.app', ['title' => __('خطوة تانية - وصال')])

@section('content')
<div class="min-h-screen flex items-center justify-center px-4 py-10">
<div class="glass w-full max-w-md p-8 fade-up">
    <div class="text-center mb-6">
        <span class="grad inline-flex w-16 h-16 rounded-3xl items-center justify-center mb-3"><x-icon name="shield" :size="32"/></span>
        <h1 class="text-2xl font-bold">{{ __('خطوة تانية') }}</h1>
        <p class="muted mt-1 text-sm">{{ __('اكتب الكود اللي ظاهر في تطبيق المصادقة، أو واحد من أكواد الاسترجاع.') }}</p>
    </div>

    <form method="POST" action="{{ route('two-factor.store') }}" class="space-y-3">
        @csrf
        <div class="field-wrap">
            <x-icon name="lock" :size="20"/>
            <input name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" dir="ltr" class="field" placeholder="{{ __('الكود') }}">
        </div>
        @error('code')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
        <button class="btn w-full" style="padding:.95rem"><x-icon name="send" :size="20"/>{{ __('دخول') }}</button>
    </form>

    <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-3 text-center">
        @csrf
        <button class="text-sm muted">{{ __('مش أنا، ارجع') }}</button>
    </form>
</div>
</div>
@endsection
