@php
    $code = '419';
    $title = __('الصفحة قديمة');
    $message = __('الصفحة قعدت مفتوحة وقت طويل، فالأمان رفض الإرسال. حدّث الصفحة وحاول تاني.');
    $second = (__('حدّث الصفحة'), request()->fullUrl());
@endphp
@include('errors.layout')
