@php
    $isReply = $isReply ?? (bool) $comment->parent_id;
    $topId = $comment->parent_id ?: $comment->id;
    $replyList = $isReply ? collect() : ($replies[$comment->id] ?? collect());
@endphp
<div data-comment-id="{{ $comment->id }}" @if($isReply) data-is-reply @endif>
<div class="flex items-start gap-2 text-sm" style="background:var(--soft);border-radius:14px;padding:8px 10px">
    <img src="{{ $comment->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
    <div class="flex-1">
        <a href="{{ route('profile.show', $comment->user) }}" class="font-bold" style="color:var(--text)">{{ $comment->user->name }}</a>
        @if($comment->audio)
            <audio controls preload="none" src="{{ $comment->audioUrl() }}" style="height:32px;max-width:220px;vertical-align:middle"></audio>
        @else
            <span style="color:var(--text)" data-comment-text>{!! $comment->linkedBody() !!}</span>
        @endif
        <div class="muted text-xs mt-1 flex items-center gap-3">
            <span>{{ $comment->created_at->diffForHumans() }}<span data-edited-mark>@if($comment->edited_at) · {{ __('معدّل') }}@endif</span></span>
            <button type="button" data-reply-btn data-parent="{{ $topId }}" @if($isReply) data-mention="{{ $comment->user->username }}" @endif class="font-bold hover:opacity-70" title="{{ __('رد') }}" aria-label="{{ __('رد على التعليق') }}" style="display:inline-flex;align-items:center;gap:4px"><x-icon name="reply" :size="14"/>{{ __('رد') }}</button>
        </div>
    </div>
    @if(auth()->id() === $comment->user_id && ! $comment->audio)
        <button type="button" data-comment-edit data-url="{{ route('comments.update', $comment) }}" data-body="{{ $comment->body }}" class="muted hover:opacity-70" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="edit" :size="14"/></button>
    @endif
    @if(auth()->id() !== $comment->user_id)
        <button type="button" data-report-open data-report-url="{{ route('comments.report', $comment) }}" class="muted hover:opacity-70" title="{{ __('إبلاغ') }}" aria-label="{{ __('إبلاغ عن التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="flag" :size="14"/></button>
    @endif
    @if(auth()->id() === $comment->user_id || auth()->id() === $post->user_id)
        <form method="POST" action="{{ route('comments.destroy', $comment) }}" data-comment-delete data-confirm="{{ __('تمسح التعليق؟') }}" data-confirm-text="{{ __('مش هتقدر ترجّعه تاني.') }}">
            @csrf @method('DELETE')
            <button class="muted hover:opacity-70" title="{{ __('مسح') }}" aria-label="{{ __('مسح التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="x" :size="15"/></button>
        </form>
    @endif
</div>
@unless($isReply)
<div data-replies class="mt-1 space-y-1" style="margin-inline-start:26px;border-inline-start:2px solid var(--line);padding-inline-start:8px">
    @foreach($replyList as $reply)
        @include('partials.comment', ['comment' => $reply, 'post' => $post, 'isReply' => true])
    @endforeach
    <form method="POST" action="{{ route('posts.comments.store', $post) }}" data-comment data-reply-form class="flex gap-2 items-center" hidden>
        @csrf
        <input type="hidden" name="parent_id" value="{{ $comment->id }}">
        <input name="body" placeholder="{{ __('اكتب ردك...') }}" class="flex-1 text-sm" style="border-radius:999px">
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('رد') }}"><x-icon name="send" :size="18"/></button>
    </form>
</div>
@endunless
</div>
