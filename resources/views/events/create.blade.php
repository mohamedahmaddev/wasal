@extends('layouts.app', ['title' => __('اعمل مناسبة')])

@section('content')
<div class="glass p-5">
    <h1 class="font-bold mb-4 flex items-center gap-2"><x-icon name="clock" :size="20"/>{{ __('اعمل مناسبة') }}</h1>

    <form method="POST" action="{{ route('events.store') }}" enctype="multipart/form-data" class="space-y-3">
        @csrf
        <input type="text" name="title" required maxlength="120" placeholder="{{ __('اسم المناسبة') }}" style="border-radius:16px">
        <textarea name="description" rows="3" maxlength="2000" placeholder="{{ __('اكتب تفاصيل المناسبة...') }}" style="border-radius:16px"></textarea>
        <input type="text" name="place" maxlength="120" placeholder="{{ __('مكان المناسبة') }}" style="border-radius:16px">
        <label class="text-xs muted block">{{ __('تبدأ امتى؟') }}
            <input type="datetime-local" name="starts_at" required style="border-radius:14px">
        </label>
        <label class="text-xs muted block">{{ __('تخلص امتى؟') }}
            <input type="datetime-local" name="ends_at" style="border-radius:14px">
        </label>
        <label class="text-xs muted block">{{ __('صورة الغلاف') }}
            <input type="file" name="cover" accept="image/*">
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="privacy" value="private">
            <span>{{ __('مناسبة خاصة (بالدعوة)') }}</span>
        </label>

        <div class="flex items-center gap-2">
            <button class="btn" style="padding:.6rem 1.3rem"><x-icon name="check" :size="18"/>{{ __('اعمل المناسبة') }}</button>
            <a href="{{ route('events.index') }}" class="ab">{{ __('إلغاء') }}</a>
        </div>
    </form>
</div>
@endsection
