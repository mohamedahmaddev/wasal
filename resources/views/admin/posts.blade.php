@extends('layouts.app', ['title' => __('البوستات').' - '.__('الأدمن')])

@section('content')
<div class="space-y-4">
    <h1 class="text-2xl font-bold text-gray-800">{{ __('البوستات') }}</h1>

    <div class="bg-white rounded-2xl shadow divide-y">
        @foreach($posts as $post)
            <div class="p-4 flex items-start gap-3">
                <img src="{{ $post->user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                <div class="flex-1 min-w-0">
                    <div class="text-sm font-bold text-gray-800">{{ $post->user->name }} <span class="text-xs text-gray-400">{{ $post->created_at->diffForHumans() }}</span></div>
                    <div class="text-sm text-gray-600 truncate">{{ $post->repost_of_id ? '🔁 '.__('ريبوست') : $post->body }}</div>
                    <div class="text-xs text-gray-400">❤️ {{ $post->likes_count }} · 💬 {{ $post->comments_count }}</div>
                </div>
                <a href="{{ route('posts.show', $post) }}" class="text-xs text-teal-700 hover:underline shrink-0">{{ __('عرض') }}</a>
                <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" onsubmit="return confirm('{{ __('تمسح البوست ده؟') }}')">
                    @csrf @method('DELETE')
                    <button class="text-xs bg-red-50 text-red-600 rounded-lg px-3 py-1.5 shrink-0">{{ __('مسح') }}</button>
                </form>
            </div>
        @endforeach
    </div>

    {{ $posts->links() }}
</div>
@endsection
