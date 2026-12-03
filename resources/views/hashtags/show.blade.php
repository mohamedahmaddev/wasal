@extends('layouts.app', ['title' => '#'.$hashtag->name])

@section('content')
<div class="space-y-5">
    <h2 class="text-xl font-bold text-teal-700" dir="auto">#{{ $hashtag->name }}</h2>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش بوستات بالهاشتاج ده لسه.') }}</div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
