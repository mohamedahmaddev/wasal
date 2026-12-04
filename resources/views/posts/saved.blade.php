@extends('layouts.app', ['title' => __('المحفوظات - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-5">
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="archive" :size="22"/>{{ __('المحفوظات') }}</h1>
        <p class="muted text-sm mt-1">{{ __('البوستات اللي حفظتها من قايمة البوست، بترتيب آخر حفظ.') }}</p>
    </div>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="glass p-6 text-center muted">{{ __('مفيش حاجة محفوظة لسه. افتح قايمة أي بوست واضغط «حفظ البوست».') }}</div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
