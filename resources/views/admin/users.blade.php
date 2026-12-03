@extends('layouts.app', ['title' => __('المستخدمين').' - '.__('الأدمن')])

@section('content')
<div class="space-y-4">
    <h1 class="text-2xl font-bold text-gray-800">{{ __('المستخدمين') }}</h1>

    <form method="GET" class="flex gap-2">
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر بالاسم أو الإيميل...') }}" class="flex-1 border rounded-lg px-4 py-2">
        <button class="bg-white border rounded-lg px-4 hover:bg-gray-50">🔍</button>
    </form>

    <div class="bg-white rounded-2xl shadow divide-y">
        @foreach($users as $user)
            <div class="p-4 flex items-center gap-3">
                <img src="{{ $user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                <div class="flex-1 min-w-0">
                    <div class="font-bold text-gray-800">
                        {{ $user->name }}
                        @if($user->is_admin)
                            <span class="bg-teal-100 text-teal-700 text-xs rounded px-1.5">{{ __('أدمن') }}</span>
                        @endif
                    </div>
                    <div class="text-xs text-gray-400" dir="ltr">{{ '@'.$user->username }} · {{ $user->email }}</div>
                    <div class="text-xs text-gray-500">{{ $user->posts_count }} {{ __('بوستات') }} · {{ $user->followers_count }} {{ __('متابِع') }}</div>
                </div>
                @if($user->id !== auth()->id())
                    <form method="POST" action="{{ route('admin.users.toggle-admin', $user) }}">
                        @csrf
                        <button class="text-xs rounded-lg px-3 py-1.5 {{ $user->is_admin ? 'bg-yellow-100 text-yellow-700' : 'bg-teal-50 text-teal-700' }}">
                            {{ $user->is_admin ? __('شيل الأدمن') : __('خليه أدمن') }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('{{ __('تمسح المستخدم ده نهائيًا؟') }}')">
                        @csrf @method('DELETE')
                        <button class="text-xs bg-red-50 text-red-600 rounded-lg px-3 py-1.5">{{ __('مسح') }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    {{ $users->withQueryString()->links() }}
</div>
@endsection
