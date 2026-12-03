@extends('layouts.app', ['title' => __('بحث - وصال')])

@section('content')
<div class="space-y-4">
    <form method="GET" action="{{ route('search') }}" class="flex gap-2">
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر على ناس...') }}" class="flex-1 border rounded-lg px-4 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        <button class="bg-white border rounded-lg px-4 hover:bg-gray-50">🔍</button>
    </form>

    @forelse($users as $user)
        <div class="bg-white rounded-2xl shadow p-4 flex items-center justify-between">
            <a href="{{ route('profile.show', $user) }}" class="flex items-center gap-3">
                <img src="{{ $user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                <div>
                    <div class="font-bold text-gray-800">{{ $user->name }}</div>
                    <div class="text-xs text-gray-400" dir="ltr">{{ '@'.$user->username }}</div>
                </div>
            </a>
            @if(auth()->id() !== $user->id)
                <form method="POST" action="{{ route('users.follow', $user) }}">
                    @csrf
                    <button class="rounded-lg px-4 py-1.5 text-sm font-bold {{ auth()->user()->isFollowing($user) ? 'bg-gray-200 text-gray-700' : 'bg-teal-700 text-white' }}">
                        {{ auth()->user()->isFollowing($user) ? __('إلغاء المتابعة') : __('متابعة') }}
                    </button>
                </form>
            @endif
        </div>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">
            {{ $q ? __('مفيش نتائج لـ').' «'.$q.'»' : __('اكتب اسم أو اسم مستخدم للبحث') }}
        </div>
    @endforelse

    @if($users instanceof \Illuminate\Pagination\AbstractPaginator)
        {{ $users->withQueryString()->links() }}
    @endif
</div>
@endsection
