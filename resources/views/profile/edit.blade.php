@extends('layouts.app', ['title' => __('تعديل البروفايل - وصال')])

@section('content')
<div class="max-w-md mx-auto bg-white rounded-2xl shadow p-8">
    <h1 class="text-2xl font-bold text-gray-800 mb-6">{{ __('تعديل البروفايل') }}</h1>

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf @method('PUT')
        <div class="flex items-center gap-4">
            <img src="{{ $user->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover" alt="">
            <input type="file" name="avatar" accept="image/*" class="text-sm text-gray-500">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('الاسم') }}</label>
            <input name="name" value="{{ old('name', $user->name) }}" required class="w-full border rounded-lg px-3 py-2">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('اسم المستخدم') }}</label>
            <input name="username" value="{{ old('username', $user->username) }}" required dir="ltr" class="w-full border rounded-lg px-3 py-2">
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('نبذة (بايو)') }}</label>
            <textarea name="bio" rows="3" class="w-full border rounded-lg px-3 py-2">{{ old('bio', $user->bio) }}</textarea>
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('باسورد جديدة (سيبها فاضية لو مش عايز تغيرها)') }}</label>
            <input type="password" name="password" dir="ltr" class="w-full border rounded-lg px-3 py-2">
        </div>
        <div>
            <input type="password" name="password_confirmation" dir="ltr" placeholder="{{ __('تأكيد الباسورد') }}" class="w-full border rounded-lg px-3 py-2">
        </div>
        <hr class="my-2">
        <h2 class="text-lg font-bold text-gray-700">{{ __('إعدادات الخصوصية') }}</h2>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('مين يشوف الستوريات بتاعتك') }}</label>
            <select name="story_privacy" class="w-full border rounded-lg px-3 py-2">
                <option value="everyone" {{ old('story_privacy', $user->story_privacy) === 'everyone' ? 'selected' : '' }}>{{ __('الكل') }}</option>
                <option value="followers" {{ old('story_privacy', $user->story_privacy) === 'followers' ? 'selected' : '' }}>{{ __('المتابعين بس') }}</option>
            </select>
        </div>
        <div>
            <label class="block text-sm text-gray-600 mb-1">{{ __('مين يقدر يبعتلك رسايل') }}</label>
            <select name="message_privacy" class="w-full border rounded-lg px-3 py-2">
                <option value="everyone" {{ old('message_privacy', $user->message_privacy) === 'everyone' ? 'selected' : '' }}>{{ __('الكل') }}</option>
                <option value="followers" {{ old('message_privacy', $user->message_privacy) === 'followers' ? 'selected' : '' }}">{{ __('المتابعين بس') }}</option>
                <option value="off" {{ old('message_privacy', $user->message_privacy) === 'off' ? 'selected' : '' }}>{{ __('محدش') }}</option>
            </select>
        </div>
        <button class="w-full bg-teal-700 text-white rounded-lg py-2 font-bold hover:bg-teal-800">{{ __('حفظ') }}</button>
    </form>
</div>
@endsection
