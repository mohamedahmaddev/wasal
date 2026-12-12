@extends('layouts.app', ['title' => __('تطبيق وصال للأندرويد')])

@section('og')
    @include('partials.og', [
        'ogType' => 'website',
        'ogTitle' => __('تطبيق وصال للأندرويد'),
        'ogDescription' => __('نفس حسابك ونفس الناس، بس أسرع في إيدك. نزّل تطبيق وصال للأندرويد.'),
        'ogImage' => url('icons/icon-512.png'),
        'ogUrl' => route('app.download'),
    ])
@endsection

@section('content')
<div class="space-y-4">
    <div class="glass p-6 text-center fade-up">
        <span class="grad inline-flex w-16 h-16 rounded-3xl items-center justify-center mb-3"><x-icon name="chat" :size="32"/></span>
        <h1 class="text-2xl font-bold">{{ __('تطبيق وصال للأندرويد') }}</h1>
        <p class="muted mt-2">{{ __('نفس حسابك ونفس الناس، بس أسرع في إيدك. الإشعارات بتظهرلك جوه التطبيق على طول، ولو التطبيق مقفول هتلاقيها مستنياك لما تفتحه.') }}</p>
        <a href="{{ $apkUrl }}" download class="btn w-full mt-5" style="padding:1rem">
            <x-icon name="send" :size="20"/>{{ __('نزّل التطبيق') }}
        </a>
        @if($apkBytes)
            <p class="muted text-xs mt-2">@if($apkVersion){{ __('الإصدار') }}: {{ $apkVersion }} · @endif{{ __('حجم الملف') }}: {{ number_format($apkBytes / 1048576, 1) }} {{ __('ميجا') }}@if($apkAt) · {{ __('آخر تحديث') }}: {{ \Illuminate\Support\Carbon::createFromTimestamp($apkAt)->locale(app()->getLocale())->translatedFormat('j F Y') }}@endif</p>
        @endif
    </div>

    <div class="glass p-5">
        <h2 class="font-bold mb-3">{{ __('إزاي تثبته') }}</h2>
        <ol class="space-y-3 text-sm">
            <li class="flex gap-3"><span class="grad w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold shrink-0">1</span><span>{{ __('دوس «نزّل التطبيق» فوق واستنى الملف ينزل.') }}</span></li>
            <li class="flex gap-3"><span class="grad w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold shrink-0">2</span><span>{{ __('لو الموبايل قال إن التثبيت من مصدر غير معروف ممنوع، افتح الإعدادات واسمح للتطبيق إنه يثبّت.') }}</span></li>
            <li class="flex gap-3"><span class="grad w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold shrink-0">3</span><span>{{ __('افتح الملف اللي نزّلته ودوس تثبيت، وبعدها ادخل بإيميلك وباسوردك زي الموقع.') }}</span></li>
        </ol>
    </div>

    <div class="glass p-5">
        <h2 class="font-bold mb-2">{{ __('إيه الجديد في النسخة دي') }}</h2>
        <ul class="space-y-2 text-sm muted">
            <li>{{ __('• الجروب أو الصفحة ممكن تكون للأعضاء بس، أو مفتوحة لأي حد — والأدمن بيحدد مين يقدر يختار.') }}</li>
            <li>{{ __('• الأدمن بيقدر يمسح أي بوست أو تعليق جوه جروبه.') }}</li>
            <li>{{ __('• غلاف للمناسبة من الموبايل، والبحث بقى بيلاقي المناسبات.') }}</li>
            <li>{{ __('• قايمة اللي عملوا لايك، وقايمة اللي عملوا ريبوست، وتاريخ تعديل البوست.') }}</li>
            <li>{{ __('• حساب مقفول: قايمة المقربين، وطلبات المتابعة تترد من التطبيق، وكتم الحسابات.') }}</li>
            <li>{{ __('• أرشفة المحادثة بقت شغالة، وسجل المكالمات الفايتة بيفتح من الإشعار.') }}</li>
            <li>{{ __('• تقويم الشهر للمناسبات، وتاب المناسبات في البروفايل.') }}</li>
            <li>{{ __('• سرعة أعلى في الفيد والإشعارات وقايمة الشات.') }}</li>
        </ul>
    </div>

    <div class="glass p-5">
        <h2 class="font-bold mb-2">{{ __('إيه اللي في التطبيق') }}</h2>
        <ul class="space-y-2 text-sm muted">
            <li>{{ __('• البوستات والستوري والريلز زي الموقع بالظبط.') }}</li>
            <li>{{ __('• شات ومكالمات صوت وفيديو.') }}</li>
            <li>{{ __('• الإشعارات والجرس جوه التطبيق، وبيتحدّثوا كل شوية وانت فاتحه.') }}</li>
            <li>{{ __('• بيشتغل على أندرويد ٧ وأحدث.') }}</li>
        </ul>
    </div>
</div>
@endsection
