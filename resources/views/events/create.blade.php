@extends('layouts.app', ['title' => __('اعمل مناسبة')])

@section('content')
<div class="glass p-5">
    <h1 class="font-bold mb-4 flex items-center gap-2"><x-icon name="clock" :size="20"/>{{ __('اعمل مناسبة') }}</h1>
    @include('events._form', [
        'event' => null,
        'action' => route('events.store'),
        'method' => 'POST',
        'submit' => __('اعمل المناسبة'),
        'date' => $date ?? '',
    ])
</div>
@endsection
