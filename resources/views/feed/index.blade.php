@extends('layouts.app', ['title' => __('الرئيسية - وصال')])

@section('content')
<div class="space-y-5">
    @include('partials.stories')

    <div class="bg-white rounded-2xl shadow p-5">
        <form method="POST" action="{{ route('posts.store') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <textarea name="body" rows="3" required placeholder="{{ __('بتفكر في إيه يا :name؟', ['name' => auth()->user()->name]) }}" class="w-full border rounded-xl px-4 py-3 focus:outline-none focus:ring-2 focus:ring-teal-500"></textarea>
            <div class="flex items-center justify-between">
                <input type="file" name="image" accept="image/*" class="text-sm text-gray-500">
                <button class="bg-teal-700 text-white rounded-lg px-6 py-2 font-bold hover:bg-teal-800">{{ __('انشر') }}</button>
            </div>
        </form>
    </div>

    <form method="GET" action="{{ route('search') }}" class="flex gap-2">
        <input name="q" value="{{ $q ?? '' }}" placeholder="{{ __('دوّر على ناس...') }}" class="flex-1 border rounded-lg px-4 py-2 focus:outline-none focus:ring-2 focus:ring-teal-500">
        <button class="bg-white border rounded-lg px-4 hover:bg-gray-50">🔍</button>
    </form>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="bg-white rounded-2xl shadow p-8 text-center text-gray-500">
            {{ __('الفيد فاضي لسه.') }}
            {{ __('اعمل فولو لناس من') }} <a href="{{ route('explore') }}" class="text-teal-700 font-bold">{{ __('استكشاف') }}</a>
            {{ __('عشان تشوف بوستاتهم هنا.') }}
        </div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
