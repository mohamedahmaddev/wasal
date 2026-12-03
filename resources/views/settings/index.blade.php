@extends('layouts.app', ['title' => __('الإعدادات - وصال')])

@section('content')
<div class="space-y-5">
    <div class="glass p-5">
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="settings" :size="22"/>{{ __('الإعدادات') }}</h1>
        <p class="muted text-sm mt-1">{{ __('التحكم في حسابك ومن تشوفه ومن ما بتشوفهوش.') }}</p>
    </div>

    <div class="glass p-5">
        <h2 class="font-bold flex items-center gap-2 mb-3"><x-icon name="globe" :size="20"/>{{ __('اللغة والحساب') }}</h2>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('lang.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" class="btn btn-soft">
                <x-icon name="globe" :size="18"/>{{ app()->getLocale() === 'ar' ? 'English' : 'عربي' }}
            </a>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="btn btn-soft" style="color:#fb7185"><x-icon name="logout" :size="18"/>{{ __('خروج') }}</button>
            </form>
        </div>
    </div>

    <div class="glass p-5" id="blocked">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="ban" :size="20" style="color:#fb7185"/>{{ __('الحسابات المحظورة') }}</h2>
        <p class="muted text-xs mb-4">{{ __('المحظورين مش بيشوفوا بوستاتك ومش بيوصلوك رسايل، ومش بيظهروا لك في الفيد ولا في البحث.') }}</p>

        <div class="space-y-2">
            @foreach($blocked as $b)
                <div class="flex items-center gap-3" data-block-row="{{ $b->id }}" style="padding:8px 0;border-bottom:1px solid var(--soft)">
                    <a href="{{ route('profile.show', $b) }}" class="flex items-center gap-3 min-w-0 flex-1">
                        <img src="{{ $b->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold truncate">{{ $b->name }}</div>
                            <div class="text-xs muted truncate" dir="ltr">{{ '@'.$b->username }}</div>
                        </div>
                    </a>
                    <form method="POST" action="{{ route('users.block', $b) }}" data-block>@csrf
                        <button class="btn btn-soft" style="padding:.5rem 1rem" title="{{ __('إلغاء الحظر') }}">
                            <x-icon name="check" :size="16"/>{{ __('إلغاء الحظر') }}
                        </button>
                    </form>
                </div>
            @endforeach
        </div>

        <p class="muted text-sm {{ $blocked->count() ? 'hidden' : '' }}" id="blocked-empty">{{ __('مفيش حد محظور دلوقتي.') }}</p>
    </div>
</div>
@endsection
