@extends('layouts.app', ['title' => __('البوستات').' - '.__('الأدمن')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="send" :size="20"/></span>
        <div class="flex-1">
            <h1 class="font-bold">{{ __('البوستات') }}</h1>
            <p class="text-xs muted">{{ $posts->total() }} {{ __('بوست على وصال') }}</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="ab">{{ __('لوحة الأدمن') }}</a>
    </div>

    <div class="space-y-3">
        @foreach($posts as $post)
            <article class="glass p-4">
                <div class="flex items-start gap-3">
                    <img src="{{ $post->user->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover shrink-0" alt="">
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-bold flex items-center gap-2 flex-wrap">
                            <a href="{{ route('profile.show', $post->user) }}" style="color:var(--text)">{{ $post->user->name }}</a>
                            <span class="text-xs muted">{{ $post->created_at->diffForHumans() }}</span>
                        </div>
                        <p class="text-sm mt-1" style="word-break:break-word">
                            @if($post->repost_of_id)
                                <span class="muted">{{ __('ريبوست') }}</span>
                            @else
                                {{ \Illuminate\Support\Str::limit($post->body, 160) }}
                            @endif
                        </p>
                        <div class="text-xs muted mt-1 flex items-center gap-3">
                            <span>{{ $post->likes_count }} {{ __('لايك') }}</span>
                            <span>{{ $post->comments_count }} {{ __('تعليق') }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap mt-3">
                    <a href="{{ route('posts.show', $post) }}" class="ab">
                        <x-icon name="compass" :size="15"/>{{ __('عرض') }}
                    </a>
                    <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" onsubmit="return confirm('{{ __('تمسح البوست ده؟') }}')">
                        @csrf @method('DELETE')
                        <button class="ab" style="background:color-mix(in srgb,var(--like) 16%,transparent);color:var(--like)">
                            <x-icon name="trash" :size="15"/>{{ __('مسح') }}
                        </button>
                    </form>
                </div>
            </article>
        @endforeach
    </div>

    {{ $posts->links() }}
</div>
@endsection
