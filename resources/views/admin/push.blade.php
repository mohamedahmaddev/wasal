@extends('layouts.app', ['title' => __('إشعارات الموبايل')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib grad" style="width:38px;height:38px;color:var(--onacc)"><x-icon name="bell" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('إشعارات الموبايل') }}</h1>
            <p class="text-xs muted">{{ __('المفتاح اللي بيخلي الإشعار يوصل والتطبيق مقفول') }}</p>
        </div>
    </div>

    @if(session('status'))
        <div class="glass p-3 text-sm">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="glass p-3 text-sm" style="color:var(--like)">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="glass p-4 space-y-2">
        <div class="flex items-center justify-between text-sm">
            <span class="muted">{{ __('مفتاح الخدمة') }}</span>
            <span class="font-bold">{{ $hasKey ? __('محفوظ ✅') : __('مش موجود') }}</span>
        </div>
        <div class="flex items-center justify-between text-sm">
            <span class="muted">{{ __('الإشعارات جاهزة') }}</span>
            <span class="font-bold">{{ $configured ? __('أيوه ✅') : __('لسه') }}</span>
        </div>
        <div class="flex items-center justify-between text-sm">
            <span class="muted">{{ __('حساب جوجل مربوط') }}</span>
            <span class="font-bold">{{ $hasRefresh ? __('أيوه') : __('لأ') }}</span>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.push.save') }}" class="glass p-4 space-y-3">
        @csrf
        <div>
            <label class="text-sm font-bold block mb-1">{{ __('مفتاح الخدمة (ملف JSON من Firebase)') }}</label>
            <textarea name="service_account" rows="6" dir="ltr" class="w-full text-xs" placeholder='{"type":"service_account", ... }'></textarea>
            <p class="text-xs muted mt-1">{{ __('من Firebase: Project settings ← Service accounts ← Generate new private key، وبعدين الزق الملف هنا زي ما هو.') }}</p>
        </div>
        <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
            <div>
                <label class="text-sm font-bold block mb-1">{{ __('OAuth client id') }}</label>
                <input type="text" name="client_id" dir="ltr" class="w-full text-xs">
            </div>
            <div>
                <label class="text-sm font-bold block mb-1">{{ __('OAuth client secret') }}</label>
                <input type="password" name="client_secret" dir="ltr" class="w-full text-xs">
            </div>
        </div>
        <button type="submit" class="ab grad" style="color:var(--onacc)">{{ __('احفظ') }}</button>
    </form>

    <div class="glass p-4 space-y-2">
        <div class="text-sm font-bold">{{ __('اربط حساب جوجل') }}</div>
        <p class="text-xs muted">{{ __('بيديك صلاحية إرسال الإشعارات بس، وبيرجع للصفحة دي لوحده.') }}</p>
        <a href="{{ route('admin.push.connect') }}" class="ab grad" style="color:var(--onacc)">{{ __('افتح شاشة الموافقة') }}</a>
    </div>

    <form method="POST" action="{{ route('admin.push.test') }}" class="glass p-4 space-y-3">
        @csrf
        <div>
            <label class="text-sm font-bold block mb-1">{{ __('جرّب إشعار') }}</label>
            <input type="text" name="token" dir="ltr" class="w-full text-xs" placeholder="{{ __('توكن الجهاز (سيبه فاضي للتجربة)') }}">
            <p class="text-xs muted mt-1">{{ __('لو المفتاح صح، جوجل هترد على التوكن نفسه. توكن وهمي بيرجع UNREGISTERED وده معناه إن الإرسال شغال.') }}</p>
        </div>
        <button type="submit" class="ab">{{ __('ابعت التجربة') }}</button>
    </form>

    @if(session('push_test'))
        @php($result = session('push_test'))
        <div class="glass p-4 text-sm space-y-1">
            <div class="font-bold">{{ __('نتيجة التجربة') }}</div>
            <div>{{ __('الحالة') }}: <span dir="ltr">{{ $result['status'] ?? 0 }}</span></div>
            <div>{{ __('نجح') }}: {{ !empty($result['ok']) ? __('أيوه') : __('لأ') }}</div>
            @if(!empty($result['error']))
                <div dir="ltr" class="text-xs muted">{{ $result['error'] }}</div>
            @endif
        </div>
    @endif
</div>
@endsection
