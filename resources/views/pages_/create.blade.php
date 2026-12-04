@extends('layouts.app', ['title' => __('صفحة جديدة - وصال')])

@section('content')
<div class="glass p-5 max-w-xl mx-auto">
    <h1 class="font-bold text-lg mb-4 flex items-center gap-2"><x-icon name="flag" :size="20"/>{{ __('صفحة جديدة') }}</h1>

    <form method="POST" action="{{ route('pages.store') }}" class="space-y-4">
        @csrf

        <div>
            <label class="text-sm muted block mb-1" for="p-name">{{ __('اسم الصفحة') }}</label>
            <input id="p-name" name="name" required maxlength="60" value="{{ old('name') }}" class="w-full" placeholder="{{ __('مثلاً: وصال') }}">
            @error('name')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="p-cat">{{ __('النوع') }}</label>
            <select id="p-cat" name="category" class="w-full">
                @foreach($categories as $c)
                    <option value="{{ $c }}" @selected(old('category') === $c)>{{ __($c) }}</option>
                @endforeach
            </select>
            @error('category')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="p-about">{{ __('نبذة') }}</label>
            <textarea id="p-about" name="about" rows="3" maxlength="300" class="w-full resize-none" style="border-radius:18px">{{ old('about') }}</textarea>
            @error('about')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div class="flex gap-2">
            <button class="btn" style="padding:.6rem 1.4rem"><x-icon name="check" :size="18"/>{{ __('اعمل الصفحة') }}</button>
            <a href="{{ route('pages.index') }}" class="ab">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
@endsection
