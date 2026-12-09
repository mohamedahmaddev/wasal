@extends('layouts.app', ['title' => __('طلبات المتابعة')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="lock" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('طلبات المتابعة') }}</h1>
            <p class="text-xs muted">{{ __('ناس عايزة تتابعك، وانت اللي تقرر.') }}</p>
        </div>
        <a href="{{ route('settings.index') }}" class="ab">{{ __('الإعدادات') }}</a>
    </div>

    @forelse($requests as $person)
        <div class="glass p-4 flex items-center gap-3">
            <a href="{{ route('profile.show', $person) }}" class="flex items-center gap-3 flex-1 min-w-0">
                <img src="{{ $person->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover shrink-0" alt="">
                <div class="min-w-0">
                    <div class="font-bold truncate" style="color:var(--text)">{{ $person->name }}</div>
                    <div class="text-xs muted" dir="ltr">{{ '@'.$person->username }}</div>
                </div>
            </a>
            <div class="flex items-center gap-2 shrink-0">
                <form method="POST" action="{{ route('followRequests.accept', $person) }}">
                    @csrf
                    <button class="btn" style="padding:.45rem .8rem" title="{{ __('قبول') }}">
                        <x-icon name="check" :size="16"/>{{ __('قبول') }}
                    </button>
                </form>
                <form method="POST" action="{{ route('followRequests.reject', $person) }}">
                    @csrf
                    <button class="ib" style="width:34px;height:34px" title="{{ __('رفض') }}">
                        <x-icon name="ban" :size="15"/>
                    </button>
                </form>
            </div>
        </div>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="lock" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش طلبات متابعة دلوقتي.') }}</div>
            <div class="text-sm muted">{{ __('لما حد يطلب يتابعك وهيبان هنا.') }}</div>
        </div>
    @endforelse

    @if($requests->hasPages())
        <div>{{ $requests->links() }}</div>
    @endif
</div>
@endsection
