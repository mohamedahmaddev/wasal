@extends('layouts.app', ['title' => __('تعديل الصفحة')])

@section('content')
<div class="glass p-5 max-w-xl mx-auto space-y-5">
    <h1 class="font-bold text-lg flex items-center gap-2"><x-icon name="edit" :size="20"/>{{ __('تعديل الصفحة') }}</h1>

    <form method="POST" action="{{ route('pages.update', $page) }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        @method('PUT')

        <div>
            <label class="text-sm muted block mb-1" for="p-cover">{{ __('صورة الغلاف') }}</label>
            @if($page->coverUrl())
                <div class="rounded-2xl overflow-hidden mb-2" style="height:120px">
                    <img src="{{ $page->coverUrl() }}" alt="" class="w-full h-full object-cover">
                </div>
            @endif
            <input id="p-cover" name="cover" type="file" accept="image/*" class="w-full text-sm">
            <div class="text-xs muted mt-1">{{ __('هتتقص تلقائيًا على شكل شريط عريض (16:9).') }}</div>
            @error('cover')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="p-name">{{ __('اسم الصفحة') }}</label>
            <input id="p-name" name="name" required maxlength="60" value="{{ old('name', $page->name) }}" class="w-full">
            @error('name')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="p-cat">{{ __('النوع') }}</label>
            <select id="p-cat" name="category" class="w-full">
                @foreach($categories as $c)
                    <option value="{{ $c }}" @selected(old('category', $page->category) === $c)>{{ __($c) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="p-about">{{ __('نبذة') }}</label>
            <textarea id="p-about" name="about" rows="3" maxlength="300" class="w-full resize-none" style="border-radius:18px">{{ old('about', $page->about) }}</textarea>
        </div>

        @if($canChooseVisibility)
        <div>
            <span class="text-sm muted block mb-1">{{ __('مين يقدر يفتح الصفحة؟') }}</span>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="guest_view" value="1" @checked(old('guest_view', $page->guest_view))>
                {{ __('مفتوح لأي حد، حتى اللي مش مسجل') }}
            </label>
            <div class="text-xs muted mt-1">{{ __('لما يقفل، اللينك بيفتح على صفحة الدخول.') }}</div>
        </div>
        @endif

        <div class="flex gap-2">
            <button class="btn" style="padding:.6rem 1.4rem"><x-icon name="check" :size="18"/>{{ __('احفظ') }}</button>
            <a href="{{ route('pages.show', $page) }}" class="ab">{{ __('إلغاء') }}</a>
        </div>
    </form>

    <div class="pt-4" style="border-top:1px solid var(--line)">
        <form method="POST" action="{{ route('pages.destroy', $page) }}"
              onsubmit="return confirm(@json(__('متأكد؟ الصفحة وبوستاتها هيتمسحوا خلاص.')))">
            @csrf
            @method('DELETE')
            <button class="ab" style="color:#fb7185"><x-icon name="trash" :size="16"/>{{ __('امسح الصفحة') }}</button>
        </form>
    </div>
</div>
@endsection
