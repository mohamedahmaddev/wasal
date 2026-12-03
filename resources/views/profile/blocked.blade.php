@extends('layouts.app', ['title' => $profileUser->name.' - '.__('وصال')])

@section('content')
<div class="bg-white rounded-2xl shadow p-8 text-center space-y-4">
    <img src="{{ $profileUser->avatarUrl() }}" class="w-20 h-20 rounded-full object-cover mx-auto" alt="">
    <h1 class="text-xl font-bold text-gray-800">{{ $profileUser->name }}</h1>
    <p class="text-gray-500">{{ $iBlocked ? __('انت عامل بلوك للمستخدم ده.') : __('الصفحة دي مش متاحة.') }}</p>
    @if($iBlocked)
        <form method="POST" action="{{ route('users.block', $profileUser) }}">
            @csrf
            <button class="bg-gray-200 text-gray-700 rounded-lg px-5 py-2 text-sm font-bold hover:bg-gray-300">{{ __('فك البلوك') }}</button>
        </form>
    @endif
</div>
@endsection
