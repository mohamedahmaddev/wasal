@foreach($messages as $message)
    @include('partials.message', ['message' => $message, 'me' => $me])
@endforeach
