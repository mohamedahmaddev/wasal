@extends('layouts.app', ['title' => __('الأرشيف - وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-5">
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="archive" :size="22"/>{{ __('الأرشيف') }}</h1>
        <p class="muted text-sm mt-1">{{ __('البوستات اللي شيلتها من بروفايلك. محدش بيشوفها غيرك، وهي لسه موجودة هنا لحد ما ترجّعها أو تمسحها خلاص.') }}</p>
    </div>

    @forelse($posts as $post)
        <div class="glass p-5">
            <div class="flex items-center gap-2 mb-2">
                <img src="{{ $post->user?->avatarUrl() }}" class="w-8 h-8 rounded-full object-cover" alt="">
                <div class="text-sm font-semibold">{{ $post->user?->name }}</div>
                <div class="text-xs muted ms-auto flex items-center gap-1">
                    <x-icon name="clock" :size="14"/>{{ $post->archived_at?->diffForHumans() }}
                </div>
            </div>

            @if(filled($post->body))
                <p class="text-sm whitespace-pre-line">{{ \Illuminate\Support\Str::limit($post->body, 400) }}</p>
            @endif
            @if($post->image)
                <img src="{{ \App\Services\MediaService::signedUrlFor($post->image) }}" class="mt-3 rounded-xl max-h-64 object-cover" alt="">
            @endif

            <div class="flex items-center gap-2 mt-4">
                <form method="POST" action="{{ route('posts.archive', $post->id) }}">
                    @csrf
                    <button class="btn btn-soft"><x-icon name="repeat" :size="16"/>{{ __('رجّعه لبروفايلي') }}</button>
                </form>
                <form method="POST" action="{{ route('posts.archive.delete', $post->id) }}" onsubmit="return confirm(@json(__('متأكد؟ البوست هيتمسح خلاص ومش هيرجع.')))">
                    @csrf @method('DELETE')
                    <button class="ab" style="color:#fb7185"><x-icon name="trash" :size="16"/>{{ __('امسحه خلاص') }}</button>
                </form>
            </div>
        </div>
    @empty
        <div class="glass p-6 text-center muted">{{ __('مفيش بوستات في الأرشيف. لو شيلت بوست من بروفايلك هتلاقيه هنا.') }}</div>
    @endforelse

    {{ $posts->links() }}
</div>
@endsection
