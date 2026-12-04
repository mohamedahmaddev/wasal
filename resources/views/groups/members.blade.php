@extends('layouts.app', ['title' => __('أعضاء :name', ['name' => $group->name])])

@section('content')
<div class="glass p-5 space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('groups.show', $group) }}" class="ib" style="width:34px;height:34px"><x-icon name="chev-r" :size="16"/></a>
        <h1 class="font-bold text-lg flex-1 truncate">{{ __('أعضاء :name', ['name' => $group->name]) }}</h1>
        <span class="text-xs muted">{{ $members->total() }}</span>
    </div>

    @if($canManage)
        <form method="POST" action="{{ route('groups.invite', $group) }}" class="flex gap-2 items-center">
            @csrf
            <input name="username" value="{{ old('username') }}" placeholder="{{ __('ضيف حد باسم المستخدم') }}" class="flex-1" style="border-radius:999px">
            <button class="ib grad" style="color:var(--onacc)" title="{{ __('ضيف للجروب') }}"><x-icon name="plus" :size="18"/></button>
        </form>
        @error('username')
            <div class="text-xs" style="color:#fb7185">{{ $message }}</div>
        @enderror
    @endif

    @foreach($members as $m)
        @php($role = $m->pivot->role)
        <div class="flex items-center gap-3 py-2" style="border-top:1px solid var(--line)">
            <a href="{{ route('profile.show', $m) }}"><img src="{{ $m->avatarUrl() }}" class="w-9 h-9 rounded-full object-cover" alt=""></a>
            <a href="{{ route('profile.show', $m) }}" class="min-w-0 flex-1">
                <span class="font-bold block truncate">{{ $m->name }}</span>
                <span class="text-xs muted" dir="ltr">{{ '@'.$m->username }}</span>
            </a>

            @if($role === 'owner')
                <span class="ab">{{ __('صاحب الجروب') }}</span>
            @elseif($role === 'admin')
                <span class="ab">{{ __('أدمن') }}</span>
            @else
                <span class="text-xs muted">{{ __('عضو') }}</span>
            @endif

            @if($canManage && $role !== 'owner')
                <form method="POST" action="{{ route('groups.members.role', [$group, $m]) }}">
                    @csrf
                    <input type="hidden" name="role" value="{{ $role === 'admin' ? 'member' : 'admin' }}">
                    <button class="ib" style="width:34px;height:34px" title="{{ $role === 'admin' ? __('شيله من الأدمنز') : __('خليه أدمن') }}">
                        <x-icon name="shield" :size="16"/>
                    </button>
                </form>
                <form method="POST" action="{{ route('groups.members.remove', [$group, $m]) }}"
                      onsubmit="return confirm(@json(__('تشيل :name من الجروب؟', ['name' => $m->name])))">
                    @csrf
                    @method('DELETE')
                    <button class="ib" style="width:34px;height:34px;color:#fb7185" title="{{ __('شيله من الجروب') }}">
                        <x-icon name="x" :size="16"/>
                    </button>
                </form>
            @endif
        </div>
    @endforeach

    <div>{{ $members->links() }}</div>
</div>
@endsection
