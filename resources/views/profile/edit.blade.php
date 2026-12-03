@extends('layouts.app', ['title' => __('تعديل البروفايل - وصال')])

@section('content')
<div class="max-w-md mx-auto space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="edit" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('تعديل البروفايل') }}</h1>
            <p class="text-xs muted">{{ __('صورتك واسمك وإعدادات الخصوصية') }}</p>
        </div>
        <a href="{{ route('profile.show', $user) }}" class="ab">{{ __('البروفايل') }}</a>
    </div>

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="glass p-5 space-y-4">
        @csrf @method('PUT')

        <div class="flex items-center gap-4">
            <img src="{{ $user->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover" alt="">
            <label class="ab" style="cursor:pointer">
                <x-icon name="image" :size="16"/>{{ __('غيّر الصورة') }}
                <input type="file" name="avatar" accept="image/*" class="hidden">
            </label>
        </div>

        @php $inputStyle = 'width:100%;background:var(--soft);border:1px solid var(--line);border-radius:14px;padding:10px 12px;color:var(--text)'; @endphp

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

        <button class="btn w-full"><x-icon name="check" :size="18"/>{{ __('حفظ') }}</button>
    </form>
</div>
@endsection
