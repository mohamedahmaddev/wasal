@extends('layouts.app', ['title' => __('استكشاف - وصال')])

@section('content')
<div class="space-y-5">
    <h2 class="text-xl font-bold text-gray-700">{{ __('أحدث البوستات على وصال') }}</h2>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">{{ __('مفيش بوستات لسه. كن أول واحد ينشر!') }}</div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
