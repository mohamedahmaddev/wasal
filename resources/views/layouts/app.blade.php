<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name', 'وصال') }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: system-ui, 'Segoe UI', Tahoma, sans-serif; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen">
    @auth
    <nav class="bg-teal-700 text-white shadow-md sticky top-0 z-50">
        <div class="max-w-3xl mx-auto px-4 py-3 flex items-center justify-between">
            <a href="{{ route('feed') }}" class="text-2xl font-bold">وصال</a>
            <div class="flex items-center gap-4 text-sm">
                <a href="{{ route('feed') }}" class="hover:underline">الرئيسية</a>
                <a href="{{ route('explore') }}" class="hover:underline">استكشاف</a>
                <a href="{{ route('notifications') }}" class="relative hover:underline">
                    الإشعارات
                    @if(auth()->user()->unreadNotifications->count())
                        <span class="absolute -top-2 -start-3 bg-red-500 text-xs rounded-full px-1.5">{{ auth()->user()->unreadNotifications->count() }}</span>
                    @endif
                </a>
                <a href="{{ route('profile.show', auth()->user()) }}" class="flex items-center gap-2 hover:underline">
                    <img src="{{ auth()->user()->avatarUrl() }}" class="w-8 h-8 rounded-full object-cover" alt="">
                    <span>{{ auth()->user()->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="bg-teal-900 rounded px-3 py-1 hover:bg-teal-800">خروج</button>
                </form>
            </div>
        </div>
    </nav>
    @endauth

    <main class="max-w-3xl mx-auto px-4 py-6">
        @if(session('status'))
            <div class="bg-teal-50 border border-teal-300 text-teal-800 rounded-lg px-4 py-2 mb-4">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="bg-red-50 border border-red-300 text-red-700 rounded-lg px-4 py-2 mb-4">
                <ul class="list-disc list-inside">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
