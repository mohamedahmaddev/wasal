@extends('layouts.app', ['title' => __('الإشعارات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-bold text-gray-700">{{ __('الإشعارات') }}</h2>
        <form method="POST" action="{{ route('notifications.read') }}">
            @csrf
            <button class="text-sm text-teal-700 hover:underline">{{ __('علّم الكل كمقروء') }}</button>
        </form>
    </div>

    @forelse($notifications as $notification)
        <a href="{{ $notification->data['url'] ?? '#' }}" class="block bg-white rounded-2xl shadow p-4 {{ $notification->read_at ? 'opacity-60' : 'border-s-4 border-teal-600' }}">
            <div class="text-gray-800">{{ $notification->data['message'] ?? '' }}</div>
            <div class="text-xs text-gray-400 mt-1">{{ $notification->created_at->diffForHumans() }}</div>
        </a>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش إشعارات لسه.') }}</div>
    @endforelse

    {{ $notifications->links() }}
</div>
@endsection
