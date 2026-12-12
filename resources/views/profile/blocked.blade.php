@extends('layouts.app', ['title' => $profileUser->name.' - '.__('وصال')])

@section('content')
<div class="glass p-10 text-center space-y-4">
    <img src="{{ $profileUser->avatarUrl() }}" class="w-20 h-20 rounded-full object-cover mx-auto" alt="">
    <h1 class="text-xl font-bold {{ $profileUser->nameClass(auth()->user()) }}">{{ $profileUser->name }}</h1>
    <p class="muted">{{ $iBlocked ? __('انت عامل بلوك للمستخدم ده.') : __('الصفحة دي مش متاحة.') }}</p>
    @if($iBlocked)
        <form method="POST" action="{{ route('users.block', $profileUser) }}">
            @csrf
            <button class="btn">{{ __('فك البلوك') }}</button>
        </form>
    @endif
</div>
@endsection
