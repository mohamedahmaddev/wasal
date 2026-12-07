@extends('layouts.app', ['title' => __('الناس - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="users" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('الناس') }}</h1>
            <p class="text-xs muted">{{ __('كل اللي على وصال، الأكثر متابعة الأول.') }} · {{ $people->total() }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('people') }}" class="glass p-3 flex items-center gap-2">
        <input name="q" value="{{ $q }}" class="input flex-1" placeholder="{{ __('دوّر بالاسم أو اسم المستخدم') }}" aria-label="{{ __('بحث في الناس') }}">
        <button class="ab"><x-icon name="search" :size="16"/>{{ __('بحث') }}</button>
    </form>

    @php($inviteLink = route('profile.show', auth()->user()))
    <div class="glass p-4">
        <h2 class="font-bold mb-1 flex items-center gap-2"><x-icon name="users" :size="18"/>{{ __('مفيش أصحابك هنا؟') }}</h2>
        <p class="text-xs muted mb-3">{{ __('ابعتلهم لينك وصال وابدأوا تتابعوا بعض.') }}</p>
        <div class="flex gap-2">
            <a class="ab flex-1 justify-center" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode(__('تعالى على وصال، هتلاقيني هنا: ').$inviteLink) }}"><x-icon name="send" :size="15"/>{{ __('ابعتها واتساب') }}</a>
            <button type="button" class="ab justify-center" data-copy="{{ $inviteLink }}" onclick="navigator.clipboard.writeText(this.dataset.copy)"><x-icon name="hash" :size="15"/>{{ __('انسخ اللينك') }}</button>
        </div>
    </div>

    @forelse($people as $person)
        <div class="glass p-4 flex items-center gap-3">
            <a href="{{ route('profile.show', $person) }}" class="flex items-center gap-3 flex-1 min-w-0">
                <img src="{{ $person->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover shrink-0" alt="">
                <div class="min-w-0">
                    <div class="font-bold truncate" style="color:var(--text)">{{ $person->name }}</div>
                    <div class="text-xs muted" dir="ltr">{{ '@'.$person->username }}</div>
                    @if($person->bio)<div class="text-xs muted truncate">{{ $person->bio }}</div>@endif
                </div>
            </a>
            <div class="text-xs muted shrink-0">{{ $person->followers_count }} {{ __('متابع') }}</div>
            @php($following = in_array($person->id, $followingIds, true))
            <form method="POST" data-follow action="{{ route('users.follow', $person) }}" class="shrink-0">
                @csrf
                <button class="ab {{ $following ? '' : 'grad' }}" style="{{ $following ? '' : 'color:var(--onacc)' }}">
                    <x-icon name="{{ $following ? 'check' : 'plus' }}" :size="15"/>{{ $following ? __('إلغاء المتابعة') : __('متابعة') }}
                </button>
            </form>
        </div>
    @empty
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="users" :size="26"/></div>
            <div class="font-bold mb-1">{{ $q !== '' ? __('مفيش حد بالاسم ده.') : __('مفيش ناس تانية لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ $q !== '' ? __('جرّب اسم تاني أو جزء من اسم المستخدم.') : __('أول ما ينضم ناس جداد هتلاقيهم هنا.') }}</div>
            <a href="{{ route('people') }}" class="btn"><x-icon name="users" :size="18"/>{{ __('كل الناس') }}</a>
        </div>
    @endforelse

    {{ $people->links() }}
</div>
@endsection
