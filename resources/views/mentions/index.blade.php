@extends('layouts.app', ['title' => __('الإشارات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="at" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('الإشارات') }}</h1>
            <p class="text-xs muted">{{ __('كل مكان اتكتب فيه @:name', ['name' => auth()->user()->username]) }}</p>
        </div>
        <a href="{{ route('notifications') }}" class="glass px-3 py-2 text-xs flex items-center gap-1">
            <x-icon name="bell" :size="14"/>{{ __('الإشعارات') }}
        </a>
    </div>

    @forelse($mentions as $row)
        <a href="{{ route('posts.show', $row['post_id']) }}{{ $row['comment_id'] ? '#comment-'.$row['comment_id'] : '' }}"
           class="block glass glass-hover p-4">
            <div class="flex items-center gap-3">
                <img src="{{ $row['author']->avatarUrl() }}" alt="" class="w-9 h-9 rounded-full object-cover" style="flex:0 0 auto">
                <div class="flex-1 min-w-0">
                    <div class="text-sm">
                        <span class="font-bold {{ $row['author']->nameClass(auth()->user()) }}">{{ $row['author']->name }}</span>
                        <span class="muted">{{ $row['kind'] === 'post' ? __('ذكرك في بوست') : __('ذكرك في تعليق') }}</span>
                    </div>
                    <div class="text-sm mt-1" style="color:var(--text)">{!! $row['snippet'] !!}</div>
                    <div class="text-xs muted mt-1">{{ $row['at']->diffForHumans() }}</div>
                </div>
            </div>
        </a>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="at" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('محدش ذكرك لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ __('لما حد يكتب @:name في بوست أو تعليق، هتلاقيه هنا.', ['name' => auth()->user()->username]) }}</div>
            <a href="{{ route('feed') }}" class="btn"><x-icon name="home" :size="18"/>{{ __('رجوع للرئيسية') }}</a>
        </div>
    @endforelse

    {{ $mentions->links() }}
</div>
@endsection
