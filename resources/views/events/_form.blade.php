{{-- The same fields make an event and change it, so the two cannot drift. --}}
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="space-y-3">
    @csrf
    @if($method !== 'POST') @method($method) @endif
    <input type="text" name="title" required maxlength="120" value="{{ old('title', $event->title ?? '') }}" placeholder="{{ __('اسم المناسبة') }}" style="border-radius:16px">
    <textarea name="description" rows="3" maxlength="2000" placeholder="{{ __('اكتب تفاصيل المناسبة...') }}" style="border-radius:16px">{{ old('description', $event->description ?? '') }}</textarea>
    <input type="text" name="place" maxlength="120" value="{{ old('place', $event->place ?? '') }}" placeholder="{{ __('مكان المناسبة') }}" style="border-radius:16px">
    <label class="text-xs muted block">{{ __('تبدأ امتى؟') }}
        <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', isset($event) ? $event->starts_at->format('Y-m-d\TH:i') : ($date ?? '')) }}" style="border-radius:14px">
    </label>
    <label class="text-xs muted block">{{ __('تخلص امتى؟') }}
        <input type="datetime-local" name="ends_at" value="{{ old('ends_at', isset($event) && $event->ends_at ? $event->ends_at->format('Y-m-d\TH:i') : '') }}" style="border-radius:14px">
    </label>
    <label class="text-xs muted block">{{ __('صورة الغلاف') }}
        <input type="file" name="cover" accept="image/*">
    </label>
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="privacy" value="private" @checked(old('privacy', isset($event) ? $event->privacy === 'private' : false))>
        <span>{{ __('مناسبة خاصة (بالدعوة)') }}</span>
    </label>

    <div class="flex items-center gap-2">
        <button class="btn" style="padding:.6rem 1.3rem"><x-icon name="check" :size="18"/>{{ $submit }}</button>
        <a href="{{ route('events.index') }}" class="ab">{{ __('إلغاء') }}</a>
    </div>
</form>
