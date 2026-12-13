<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} - {{ config('app.name', 'Wasal') }}</title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/wasal.css?v=8">
    <link rel="stylesheet" href="/css/wasal-tailwind.css?v={{ @filemtime(public_path('css/wasal-tailwind.css')) }}">
</head>
<body class="min-h-screen flex items-center justify-center px-4 py-10">
    <main class="glass p-8 md:p-10 max-w-md w-full text-center">
        <a href="{{ url('/') }}" class="inline-flex items-center gap-2 mb-6">
            <span class="grad w-10 h-10 rounded-2xl flex items-center justify-center"><x-icon name="chat" :size="22"/></span>
            <span class="text-2xl font-bold grad-text">{{ __('وصال') }}</span>
        </a>
        <div class="text-6xl font-bold grad-text mb-2" dir="ltr">{{ $code }}</div>
        <h1 class="text-lg font-bold mb-2">{{ $title }}</h1>
        <p class="muted mb-6 leading-relaxed">{{ $message }}</p>
        <div class="flex flex-col sm:flex-row gap-2 justify-center">
            <a href="{{ url('/') }}" class="btn">{{ __('رجوع للرئيسية') }}</a>
            @isset($second)
                <a href="{{ $second[1] }}" class="btn btn-soft">{{ $second[0] }}</a>
            @endisset
        </div>
    </main>
</body>
</html>
