@extends('layouts.app', ['title' => __('المستخدمين').' - '.__('الأدمن')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="users" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('المستخدمين') }}</h1>
            <p class="text-xs muted">{{ $users->total() }} {{ __('حساب على وصال') }}</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="ab">{{ __('لوحة الأدمن') }}</a>
    </div>

    <form method="GET" class="glass p-3 flex items-center gap-2">
        <x-icon name="search" :size="18" class="muted"/>
        <input name="q" value="{{ $q }}" placeholder="{{ __('دوّر بالاسم أو الإيميل...') }}"
               class="flex-1 bg-transparent border-0 outline-none text-sm" style="color:var(--text)">
        <button class="ab" type="submit">{{ __('دوّر') }}</button>
    </form>

    <div class="space-y-3">
        @foreach($users as $user)
            <article class="glass p-4">
                <div class="flex items-center gap-3">
                    <img src="{{ $user->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover shrink-0" alt="">
                    <div class="flex-1 min-w-0">
                        <div class="font-bold flex items-center gap-2 flex-wrap">
                            <a href="{{ route('profile.show', $user) }}" style="color:var(--text)">{{ $user->name }}</a>
                            @if($user->is_admin)
                                <span class="text-[11px] font-bold" style="background:color-mix(in srgb,var(--acc) 18%,transparent);color:var(--acc);border-radius:999px;padding:2px 8px">{{ __('أدمن') }}</span>
                            @endif
                        </div>
                        <div class="text-xs muted" dir="ltr">{{ '@'.$user->username }} · {{ $user->email }}</div>
                        <div class="text-xs muted">{{ $user->posts_count }} {{ __('بوستات') }} · {{ $user->followers_count }} {{ __('متابِع') }}</div>
                    </div>
                </div>

                @if($user->id !== auth()->id())
                    <div class="flex items-center gap-2 flex-wrap mt-3">
                        <form method="POST" action="{{ route('admin.users.toggle-admin', $user) }}">
                            @csrf
                            <button class="ab">
                                <x-icon name="shield" :size="15"/>{{ $user->is_admin ? __('شيل الأدمن') : __('خليه أدمن') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('{{ __('تمسح المستخدم ده نهائيًا؟') }}')">
                            @csrf @method('DELETE')
                            <button class="ab" style="background:color-mix(in srgb,var(--like) 16%,transparent);color:var(--like)">
                                <x-icon name="trash" :size="15"/>{{ __('مسح') }}
                            </button>
                        </form>
                    </div>
                @endif
            </article>
        @endforeach
    </div>

    {{ $users->links() }}
</div>
@endsection
