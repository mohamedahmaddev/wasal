@extends('layouts.app', ['title' => __('تعديل البروفايل - وصال')])

@section('content')
<div class="profile-edit max-w-md mx-auto space-y-4">
    <div class="profile-edit-header glass p-4 flex flex-wrap items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="edit" :size="20"/></span>
        <div class="flex-1 min-w-0">
            <h1 class="font-bold">{{ __('تعديل البروفايل') }}</h1>
            <p class="text-xs muted">{{ __('صورتك واسمك وإعدادات الخصوصية') }}</p>
        </div>
        <a href="{{ route('profile.show', $user) }}" class="ab">{{ __('البروفايل') }}</a>
    </div>

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="profile-edit-form glass p-5 space-y-4">
        @csrf @method('PUT')

        <div>
            <label class="block text-sm muted mb-1">{{ __('غلاف البروفايل') }}</label>
            <label class="block cursor-pointer" title="{{ __('غيّر الغلاف') }}">
                <div id="cover-preview" class="h-28 rounded-2xl" style="background-image:{{ $user->coverUrl() ? 'url('.$user->coverUrl().')' : 'linear-gradient(135deg,var(--ga),var(--gb) 60%,#f472b6)' }};background-size:cover;background-position:center"></div>
                <input type="file" id="cover-input" accept="image/*" class="hidden">
            </label>
            <p class="text-xs muted mt-1">{{ __('صورة عريضة، بتتغير أول ما تختارها.') }}</p>
            <button type="button" id="cover-remove" data-remove-cover class="ab mt-2 {{ $user->cover ? '' : 'hidden' }}"><x-icon name="trash" :size="16"/>{{ __('شيل الغلاف') }}</button>
        </div>

        <div class="profile-edit-avatar flex items-center gap-4">
            <img src="{{ $user->avatarUrl() }}" id="avatar-preview" data-avatar class="w-16 h-16 rounded-full object-cover shrink-0" alt="">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <label class="ab" style="cursor:pointer">
                    <x-icon name="image" :size="16"/>{{ __('غيّر الصورة') }}
                    <input type="file" name="avatar" id="avatar-input" accept="image/*" class="hidden">
                </label>
                <button type="button" id="avatar-remove" data-remove-avatar class="ab {{ $user->avatar ? '' : 'hidden' }}"><x-icon name="trash" :size="16"/>{{ __('شيل الصورة') }}</button>
            </div>
        </div>

        @php $inputStyle = 'width:100%;min-width:0;max-width:100%;background:var(--soft);border:1px solid var(--line);border-radius:14px;padding:10px 12px;color:var(--text)'; @endphp

        <div>
            <label class="block text-sm muted mb-1">{{ __('الاسم') }}</label>
            <input name="name" value="{{ old('name', $user->name) }}" required style="{{ $inputStyle }}">
            <p class="text-xs muted mt-1">
                @php $next = $user->name_changed_at && ! $user->is_admin ? $user->name_changed_at->copy()->addDays(\App\Services\ProfileService::RENAME_COOLDOWN_DAYS) : null; @endphp
                @if($next && $next->isFuture())
                    {{ __('الاسم واسم المستخدم بيتغيروا مرة كل :days يوم. التغيير الجاي بعد :left يوم.', ['days' => \App\Services\ProfileService::RENAME_COOLDOWN_DAYS, 'left' => (int) ceil(now()->diffInDays($next, false))]) }}
                @else
                    {{ __('الاسم واسم المستخدم بيتغيروا مرة كل :days يوم.', ['days' => \App\Services\ProfileService::RENAME_COOLDOWN_DAYS]) }}
                @endif
            </p>
        </div>
        <div>
            <label class="block text-sm muted mb-1">{{ __('اسم المستخدم') }}</label>
            <input name="username" value="{{ old('username', $user->username) }}" required dir="ltr" style="{{ $inputStyle }}">
            <p class="text-xs muted mt-1">{{ __('نفس القاعدة على اسم المستخدم، ولو غيّرته اللينك القديم مش هيشتغل.') }}</p>
        </div>
        <div>
            <label class="block text-sm muted mb-1">{{ __('نبذة (بايو)') }}</label>
            <textarea name="bio" rows="3" style="{{ $inputStyle }}">{{ old('bio', $user->bio) }}</textarea>
        </div>
        <div>
            <label class="block text-sm muted mb-1">{{ __('باسورد جديدة (سيبها فاضية لو مش عايز تغيرها)') }}</label>
            <input type="password" name="password" dir="ltr" style="{{ $inputStyle }}">
        </div>
        <div>
            <input type="password" name="password_confirmation" dir="ltr" placeholder="{{ __('تأكيد الباسورد') }}" style="{{ $inputStyle }}">
        </div>

        <div style="height:1px;background:var(--line)"></div>

        <h2 class="font-bold">{{ __('إعدادات الخصوصية') }}</h2>
        <div>
            <label class="block text-sm muted mb-1">{{ __('مين يشوف الستوريات بتاعتك') }}</label>
            <select name="story_privacy" style="{{ $inputStyle }}">
                <option value="everyone" {{ old('story_privacy', $user->story_privacy) === 'everyone' ? 'selected' : '' }}>{{ __('الكل') }}</option>
                <option value="followers" {{ old('story_privacy', $user->story_privacy) === 'followers' ? 'selected' : '' }}>{{ __('المتابعين بس') }}</option>
            </select>
        </div>
        <div>
            <label class="block text-sm muted mb-1">{{ __('مين يقدر يبعتلك رسايل') }}</label>
            <select name="message_privacy" style="{{ $inputStyle }}">
                <option value="everyone" {{ old('message_privacy', $user->message_privacy) === 'everyone' ? 'selected' : '' }}>{{ __('الكل') }}</option>
                <option value="followers" {{ old('message_privacy', $user->message_privacy) === 'followers' ? 'selected' : '' }}>{{ __('المتابعين بس') }}</option>
                <option value="off" {{ old('message_privacy', $user->message_privacy) === 'off' ? 'selected' : '' }}>{{ __('محدش') }}</option>
            </select>
        </div>

        <div>
            <label class="block text-sm muted mb-1">{{ __('مين يشوف إنك متصل') }}</label>
            <select name="presence_privacy" style="{{ $inputStyle }}">
                <option value="everyone" {{ old('presence_privacy', $user->presence_privacy) === 'everyone' ? 'selected' : '' }}>{{ __('الكل') }}</option>
                <option value="followers" {{ old('presence_privacy', $user->presence_privacy) === 'followers' ? 'selected' : '' }}>{{ __('المتابعين بس') }}</option>
                <option value="nobody" {{ old('presence_privacy', $user->presence_privacy) === 'nobody' ? 'selected' : '' }}>{{ __('محدش') }}</option>
            </select>
        </div>

        <button class="btn w-full"><x-icon name="check" :size="18"/>{{ __('حفظ') }}</button>
    </form>
</div>
<script>
(function () {
    const input = document.getElementById('avatar-input');
    const csrf = (document.querySelector('meta[name=csrf-token]') || {}).content
        || (document.querySelector('input[name=_token]') || {}).value || '';
    const url = @json(route('profile.avatar'));

    input.addEventListener('change', async function () {
        const file = this.files && this.files[0];
        if (! file) return;

        const data = new FormData();
        data.append('avatar', file);
        data.append('_token', csrf);

        const preview = document.getElementById('avatar-preview');
        if (preview) preview.style.opacity = '.5';

        try {
            const res = await fetch(url, {
                method: 'POST',
                body: data,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            });
            const body = await res.json().catch(() => ({}));

            if (res.ok && body.url) {
                // Every avatar on the page changes at once: no reload.
                document.querySelectorAll('[data-avatar]').forEach(function (img) {
                    img.src = body.thumb || body.url;
                });
                if (window.wasalToast) wasalToast(body.message);
            } else if (window.wasalToast) {
                const first = body.errors ? Object.values(body.errors)[0][0] : (body.message || @json(__('مش قادر أرفع الصورة.')));
                wasalToast(first);
            }
        } catch (e) {
            if (window.wasalToast) wasalToast(@json(__('مش قادر أرفع الصورة.')));
        } finally {
            if (preview) preview.style.opacity = '';
            this.value = '';
        }
    });
})();
</script>
@include('partials.cover-upload')
<script>
(function () {
    const csrf = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
    function wire(btnId, url, after) {
        const btn = document.getElementById(btnId);
        if (! btn) return;
        btn.addEventListener('click', async function () {
            if (! confirm(@json(__('متأكد إنك عايز تشيلها؟')))) return;
            const res = await fetch(url, {method: 'DELETE', headers: {'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
            const body = await res.json().catch(() => ({}));
            if (res.ok) { btn.classList.add('hidden'); after(body); }
            if (window.wasalToast) wasalToast(body.message || @json(__('حصلت مشكلة.')));
        });
    }
    wire('avatar-remove', @json(route('profile.avatar.remove')), function (b) {
        document.querySelectorAll('[data-avatar]').forEach(function (i) { i.src = b.url; });
    });
    wire('cover-remove', @json(route('profile.cover.remove')), function () {
        const box = document.getElementById('cover-preview');
        if (box) box.style.backgroundImage = 'linear-gradient(135deg,var(--ga),var(--gb) 60%,#f472b6)';
    });
    // After a new upload the remove buttons come back.
    ['avatar-input', 'cover-input'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', function () {
            setTimeout(function () { document.getElementById(id === 'avatar-input' ? 'avatar-remove' : 'cover-remove').classList.remove('hidden'); }, 1500);
        });
    });
})();
</script>
@endsection
