@extends('layouts.app', ['title' => __('الجروبات - وصال')])

@section('content')
<div class="space-y-5">
    <div class="glass p-4 flex items-center gap-3">
        <x-icon name="users" :size="22"/>
        <h1 class="font-bold text-lg flex-1">{{ __('الجروبات') }}</h1>
        <a href="{{ route('groups.create') }}" class="btn" style="padding:.55rem 1.1rem">
            <x-icon name="plus" :size="16"/>{{ __('جروب جديد') }}
        </a>
    </div>

    <form method="GET" action="{{ route('groups.index') }}" class="glass p-3 flex flex-wrap gap-2 items-center">
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر على جروب أو صاحب جروب') }}" class="flex-1" style="border-radius:999px;min-width:180px">
        <select name="sort" class="text-sm" onchange="this.form.submit()" style="border-radius:999px">
            <option value="new" @selected($sort === 'new')>{{ __('الأحدث') }}</option>
            <option value="members" @selected($sort === 'members')>{{ __('الأكبر') }}</option>
        </select>
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('بحث') }}"><x-icon name="search" :size="18"/></button>
    </form>

    @if($mine->count())
        <div class="glass p-4">
            <h2 class="font-bold mb-3">{{ __('جروباتي') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach($mine as $g)
                    <a href="{{ route('groups.show', $g) }}" class="glass glass-hover p-3 flex items-center gap-3">
                        <span class="grad rounded-2xl flex items-center justify-center" style="width:42px;height:42px"><x-icon name="users" :size="20"/></span>
                        <span class="min-w-0">
                            <span class="font-bold block truncate">{{ $g->name }}</span>
                            <span class="text-xs muted">{{ trans_choice(':count عضو|:count عضو', $g->members_count, ['count' => $g->members_count]) }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="glass p-4">
        <h2 class="font-bold mb-3">{{ __('اكتشف جروبات') }}</h2>

        @forelse($groups as $g)
            <div class="flex items-center gap-3 py-3" style="border-top:1px solid var(--line)">
                <a href="{{ route('groups.show', $g) }}" class="grad rounded-2xl flex items-center justify-center shrink-0" style="width:44px;height:44px"><x-icon name="users" :size="20"/></a>
                <a href="{{ route('groups.show', $g) }}" class="min-w-0 flex-1">
                    <span class="font-bold block truncate">{{ $g->name }}</span>
                    <span class="text-xs muted block truncate">
                        {{ $g->owner?->name }} · {{ $g->members_count }} {{ __('عضو') }}
                        @if($g->privacy === 'private') · {{ __('مقفول') }} @endif
                    </span>
                </a>
                <a href="{{ route('groups.show', $g) }}" class="ab">{{ __('افتح') }}</a>
            </div>
        @empty
            <div class="p-8 text-center muted">
                <x-icon name="users" :size="36" class="mx-auto mb-2"/>
                {{ $q !== '' ? __('مفيش جروبات بالاسم ده.') : __('مفيش جروبات لسه. ابدأ واحد.') }}
            </div>
        @endforelse

        <div class="mt-3">{{ $groups->links() }}</div>
    </div>
</div>
@endsection
