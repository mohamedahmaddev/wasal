@extends('layouts.app', ['title' => __('جروب جديد - وصال')])

@section('content')
<div class="glass p-5 max-w-xl mx-auto">
    <h1 class="font-bold text-lg mb-4 flex items-center gap-2"><x-icon name="users" :size="20"/>{{ __('جروب جديد') }}</h1>

    <form method="POST" action="{{ route('groups.store') }}" class="space-y-4">
        @csrf

        <div>
            <label class="text-sm muted block mb-1" for="g-name">{{ __('اسم الجروب') }}</label>
            <input id="g-name" name="name" required maxlength="60" value="{{ old('name') }}" class="w-full" placeholder="{{ __('مثلاً: مبرمجين الإسكندرية') }}">
            @error('name')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="g-desc">{{ __('عن الجروب') }}</label>
            <textarea id="g-desc" name="description" rows="3" maxlength="300" class="w-full resize-none" style="border-radius:18px">{{ old('description') }}</textarea>
            @error('description')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <span class="text-sm muted block mb-1">{{ __('الخصوصية') }}</span>
            <div class="flex gap-2">
                <label class="ab"><input type="radio" name="privacy" value="public" @checked(old('privacy', 'public') === 'public') class="hidden">{{ __('عام — أي حد يشوفه') }}</label>
                <label class="ab"><input type="radio" name="privacy" value="private" @checked(old('privacy') === 'private') class="hidden">{{ __('مقفول — الأعضاء بس') }}</label>
            </div>
            @error('privacy')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div class="flex gap-2">
            <button class="btn" style="padding:.6rem 1.4rem"><x-icon name="check" :size="18"/>{{ __('اعمل الجروب') }}</button>
            <a href="{{ route('groups.index') }}" class="ab">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
@endsection
