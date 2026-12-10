@extends('layouts.app', ['title' => __('الإشعارات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="bell" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('الإشعارات') }}</h1>
            <p class="text-xs muted">{{ __('كل اللي حصل على حسابك') }}</p>
        </div>
        <a href="{{ route('mentions') }}" class="glass px-3 py-2 text-xs flex items-center gap-1">
            <x-icon name="at" :size="14"/>{{ __('الإشارات') }}
        </a>
        @if($notifications->count())
            <form method="POST" action="{{ route('notifications.read') }}">
                @csrf
                <button class="ab"><x-icon name="check" :size="16"/>{{ __('علّم الكل كمقروء') }}</button>
            </form>
        @endif
    </div>

    @php
        $filters = [
            '' => __('الكل'),
            'like' => __('لايكات'),
            'comment' => __('تعليقات'),
            'reply' => __('ردود'),
            'repost' => __('ريبوست'),
            'reaction' => __('تفاعلات'),
            'follow' => __('متابعات'),
            'event' => __('مناسبات'),
            'topic' => __('توبيكات'),
            'mention' => __('إشارات'),
        ];
        $current = $kind ?? '';
    @endphp
    <div class="flex flex-wrap items-center gap-2" style="font-size:.82rem">
        @foreach($filters as $key => $label)
            <a href="{{ route('notifications', array_filter(['type' => $key !== '' ? $key : null, 'unread' => $unread ? 1 : null])) }}"
               class="px-2 py-1"
               style="border-radius:999px;border:1px solid {{ $current === $key ? 'var(--acc)' : 'var(--line)' }};color:{{ $current === $key ? 'var(--acc)' : 'var(--muted)' }};background:var(--soft)">{{ $label }}</a>
        @endforeach
        <a href="{{ route('notifications', array_filter(['type' => $kind, 'unread' => $unread ? null : 1])) }}"
           class="px-2 py-1 flex items-center gap-1"
           style="border-radius:999px;border:1px solid {{ $unread ? 'var(--acc)' : 'var(--line)' }};color:{{ $unread ? 'var(--acc)' : 'var(--muted)' }};background:var(--soft)">
            <x-icon name="bell" :size="13"/>{{ __('غير المقروءة') }}
        </a>
    </div>

    @forelse($rows as $row)
        @php $notification = $row['n']; @endphp
        <a href="{{ route('notifications.open', $notification->id) }}" class="block glass glass-hover p-4 {{ $row['unread'] ? '' : 'opacity-60' }}" style="{{ $row['unread'] ? 'border-inline-start:4px solid var(--acc)' : '' }}">
            @php $actor = isset($notification->data['actor_id']) ? ($actors[$notification->data['actor_id']] ?? null) : null; @endphp
            <div class="flex items-center gap-3">
                @if($actor)
                    <img src="{{ $actor->avatarUrl() }}" alt="" class="w-9 h-9 rounded-full object-cover" style="flex:0 0 auto">
                @endif
                <div style="color:var(--text)">
                    {{ \App\Support\NotificationText::for($notification->data) }}
                    @if($row['others'] > 0)
                        <span class="text-xs muted">· {{ __('و :n كمان', ['n' => $row['others']]) }}</span>
                    @endif
                </div>
            </div>
            <div class="text-xs muted mt-1">{{ $notification->created_at->diffForHumans() }}</div>
        </a>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="bell" :size="26"/></div>
            @if($current !== '' || $unread)
                <div class="font-bold mb-1">{{ __('مفيش إشعارات في الفلتر ده.') }}</div>
                <div class="text-sm muted mb-5">{{ __('جرّب فلتر تاني أو شوف الكل.') }}</div>
                <a href="{{ route('notifications') }}" class="btn"><x-icon name="bell" :size="18"/>{{ __('كل الإشعارات') }}</a>
            @else
                <div class="font-bold mb-1">{{ __('مفيش إشعارات لسه.') }}</div>
                <div class="text-sm muted mb-5">{{ __('لما حد يعمل لايك أو تعليق أو يتابعك، هتلاقي الخبر هنا.') }}</div>
                <a href="{{ route('feed') }}" class="btn"><x-icon name="home" :size="18"/>{{ __('رجوع للرئيسية') }}</a>
            @endif
        </div>
    @endforelse

    {{ $notifications->links() }}
</div>
@endsection
