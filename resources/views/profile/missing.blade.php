@php
    $code = '@'.$handle;
    $title = __('الحساب مش موجود');
    $message = __('مفيش حساب بالاسم :handle. يمكن صاحبه غيّر الاسم أو قفل الحساب، واللينك القديم فضل في مكانه.', ['handle' => '@'.$handle]);
    $second = [__('استكشف'), url('explore')];
@endphp
@include('errors.layout')
