@extends('layouts.app', ['title' => __('تعديل الجروب')])

@section('content')
<div class="glass p-5 max-w-xl mx-auto space-y-5">
    <h1 class="font-bold text-lg flex items-center gap-2"><x-icon name="edit" :size="20"/>{{ __('تعديل الجروب') }}</h1>

    <form method="POST" action="{{ route('groups.update', $group) }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        @method('PUT')

        <div>
            <label class="text-sm muted block mb-1" for="g-cover">{{ __('صورة الغلاف') }}</label>
            @if($group->coverUrl())
                <div class="rounded-2xl overflow-hidden mb-2" style="height:120px">
                    <img src="{{ $group->coverUrl() }}" alt="" class="w-full h-full object-cover">
                </div>
            @endif
            <input id="g-cover" name="cover" type="file" accept="image/*" class="w-full text-sm">
            <div class="text-xs muted mt-1">{{ __('هتتقص تلقائيًا على شكل شريط عريض (16:9).') }}</div>
            @error('cover')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="g-name">{{ __('اسم الجروب') }}</label>
            <input id="g-name" name="name" required maxlength="60" value="{{ old('name', $group->name) }}" class="w-full">
            @error('name')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <label class="text-sm muted block mb-1" for="g-desc">{{ __('عن الجروب') }}</label>
            <textarea id="g-desc" name="description" rows="3" maxlength="300" class="w-full resize-none" style="border-radius:18px">{{ old('description', $group->description) }}</textarea>
            @error('description')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        <div>
            <span class="text-sm muted block mb-1">{{ __('الخصوصية') }}</span>
            <div class="flex gap-2">
                <label class="ab"><input type="radio" name="privacy" value="public" @checked(old('privacy', $group->privacy) === 'public') class="hidden">{{ __('عام') }}</label>
                <label class="ab"><input type="radio" name="privacy" value="private" @checked(old('privacy', $group->privacy) === 'private') class="hidden">{{ __('مقفول') }}</label>
            </div>
            @error('privacy')<div class="text-xs mt-1" style="color:#fb7185">{{ $message }}</div>@enderror
        </div>

        @if($canChooseVisibility)
        <div>
            <span class="text-sm muted block mb-1">{{ __('مين يقدر يفتح الجروب؟') }}</span>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="guest_view" value="1" @checked(old('guest_view', $group->guest_view))>
                {{ __('مفتوح لأي حد، حتى اللي مش مسجل') }}
            </label>
            <div class="text-xs muted mt-1">{{ __('لما يقفل، اللينك بيفتح على صفحة الدخول. وبيشتغل مع جروب «عام» بس: الجروب المقفول بيفضل للأعضاء.') }}</div>
        </div>
        @endif

        <div class="flex gap-2">
            <button class="btn" style="padding:.6rem 1.4rem"><x-icon name="check" :size="18"/>{{ __('احفظ') }}</button>
            <a href="{{ route('groups.show', $group) }}" class="ab">{{ __('إلغاء') }}</a>
        </div>
    </form>

    <div class="pt-4" style="border-top:1px solid var(--line)">
        <form method="POST" action="{{ route('groups.destroy', $group) }}"
              onsubmit="return confirm(@json(__('متأكد؟ الجروب وبوستاته هيتمسحوا خلاص.')))">
            @csrf
            @method('DELETE')
            <button class="ab" style="color:#fb7185"><x-icon name="trash" :size="16"/>{{ __('امسح الجروب') }}</button>
        </form>
    </div>
</div>
@endsection
