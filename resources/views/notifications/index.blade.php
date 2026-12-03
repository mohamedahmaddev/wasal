@extends('layouts.app', ['title' => __('الإشعارات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-bold flex items-center gap-2"><x-icon name="bell" :size="22"/>{{ __('الإشعارات') }}</h2>
        <form method="POST" action="{{ route('notifications.read') }}">
            @csrf
            <button class="ab"><x-icon name="check" :size="16"/>{{ __('علّم الكل كمقروء') }}</button>
        </form>
    </div>

    @forelse($notifications as $notification)
        <a href="{{ $notification->data['url'] ?? '#' }}" class="block glass glass-hover p-4 {{ $notification->read_at ? 'opacity-60' : '' }}" style="{{ $notification->read_at ? '' : 'border-inline-start:4px solid var(--acc)' }}">
            <div class="text-gray-800">{{ $notification->data['message'] ?? '' }}</div>
            <div class="text-xs text-gray-400 mt-1">{{ $notification->created_at->diffForHumans() }}</div>
        </a>
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش إشعارات لسه.') }}</div>
    @endforelse

    {{ $notifications->links() }}
</div>
@endsection
