<div class="flex items-start gap-2 text-sm" data-comment-id="{{ $comment->id }}" style="background:var(--soft);border-radius:14px;padding:8px 10px">
    <img src="{{ $comment->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
    <div class="flex-1">
        <a href="{{ route('profile.show', $comment->user) }}" class="font-bold" style="color:var(--text)">{{ $comment->user->name }}</a>
        @if($comment->audio)
            <audio controls preload="none" src="{{ $comment->audioUrl() }}" style="height:32px;max-width:220px;vertical-align:middle"></audio>
        @else
            <span style="color:var(--text)">{!! $comment->linkedBody() !!}</span>
        @endif
    </div>
    @if(auth()->id() === $comment->user_id || auth()->id() === $post->user_id)
        <form method="POST" action="{{ route('comments.destroy', $comment) }}" data-comment-delete data-confirm="{{ __('تمسح التعليق؟') }}" data-confirm-text="{{ __('مش هتقدر ترجّعه تاني.') }}">
            @csrf @method('DELETE')
            <button class="muted hover:opacity-70" title="{{ __('مسح') }}" aria-label="{{ __('مسح التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="x" :size="15"/></button>
        </form>
    @endif
</div>
