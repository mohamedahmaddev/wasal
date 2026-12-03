@extends('layouts.app', ['title' => __('بوست').' - '.$post->user->name])

@section('content')
<div class="space-y-5">
    @include('partials.post', ['post' => $post, 'showAll' => true])
</div>
@endsection
