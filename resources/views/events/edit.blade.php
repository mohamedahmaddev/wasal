@extends('layouts.app', ['title' => __('عدّل المناسبة')])

@section('content')
<div class="glass p-5">
    <h1 class="font-bold mb-4 flex items-center gap-2"><x-icon name="clock" :size="20"/>{{ __('عدّل المناسبة') }}</h1>
    @include('events._form', [
        'event' => $event,
        'action' => route('events.update', $event),
        'method' => 'PUT',
        'submit' => __('احفظ التعديل'),
    ])
</div>
@endsection
