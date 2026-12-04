@extends('layouts.app', ['title' => __('الصفحات - وصال')])

@section('content')
<div class="space-y-5">
    <div class="glass p-4 flex items-center gap-3">
        <x-icon name="flag" :size="22"/>
        <h1 class="font-bold text-lg flex-1">{{ __('الصفحات') }}</h1>
        <a href="{{ route('pages.create') }}" class="btn" style="padding:.55rem 1.1rem">
            <x-icon name="plus" :size="16"/>{{ __('صفحة جديدة') }}
        </a>
    </div>

    @if($owned->count())
        <div class="glass p-4">
            <h2 class="font-bold mb-3">{{ __('صفحاتي') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach($owned as $p)
                    <a href="{{ route('pages.show', $p) }}" class="glass glass-hover p-3 flex items-center gap-3">
                        <span class="grad rounded-2xl flex items-center justify-center" style="width:42px;height:42px"><x-icon name="flag" :size="20"/></span>
                        <span class="min-w-0">
                            <span class="font-bold block truncate">{{ $p->name }}</span>
                            <span class="text-xs muted">{{ $p->followers_count }} {{ __('متابع') }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <form method="GET" action="{{ route('pages.index') }}" class="glass p-3 flex flex-wrap gap-2 items-center">
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر على صفحة أو صاحبها') }}" class="flex-1" style="border-radius:999px;min-width:180px">
        <select name="category" class="text-sm" onchange="this.form.submit()" style="border-radius:999px">
            <option value="">{{ __('كل الأنواع') }}</option>
            @foreach($categories as $cat)
                <option value="{{ $cat }}" @selected($category === $cat)>{{ __($cat) }}</option>
            @endforeach
        </select>
        <select name="sort" class="text-sm" onchange="this.form.submit()" style="border-radius:999px">
            <option value="new" @selected($sort === 'new')>{{ __('الأحدث') }}</option>
            <option value="followers" @selected($sort === 'followers')>{{ __('الأكثر متابعين') }}</option>
        </select>
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('بحث') }}"><x-icon name="search" :size="18"/></button>
    </form>

    @if($mine->count())
        <div class="glass p-4">
            <h2 class="font-bold mb-3">{{ __('بتتابعها') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($mine as $p)
                    <a href="{{ route('pages.show', $p) }}" class="ab">{{ $p->name }}</a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="glass p-4">
        <h2 class="font-bold mb-3">{{ __('كل الصفحات') }}</h2>

        @forelse($pages as $p)
            <div class="flex items-center gap-3 py-3" style="border-top:1px solid var(--line)">
                <a href="{{ route('pages.show', $p) }}" class="grad rounded-2xl flex items-center justify-center shrink-0" style="width:44px;height:44px"><x-icon name="flag" :size="20"/></a>
                <a href="{{ route('pages.show', $p) }}" class="min-w-0 flex-1">
                    <span class="font-bold block truncate">{{ $p->name }}</span>
                    <span class="text-xs muted block truncate">{{ $p->owner?->name }} · {{ $p->followers_count }} {{ __('متابع') }}</span>
                </a>
                <a href="{{ route('pages.show', $p) }}" class="ab">{{ __('افتح') }}</a>
            </div>
        @empty
            <div class="p-8 text-center muted">
                <x-icon name="flag" :size="36" class="mx-auto mb-2"/>
                {{ $q !== '' || $category !== '' ? __('مفيش صفحات بالفلتر ده.') : __('مفيش صفحات لسه. اعمل واحدة.') }}
            </div>
        @endforelse

        <div class="mt-3">{{ $pages->links() }}</div>
    </div>
</div>
@endsection
