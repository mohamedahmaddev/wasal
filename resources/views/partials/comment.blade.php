@php
    $isReply = $isReply ?? (bool) $comment->parent_id;
    $replies = $replies ?? collect();
    $depth = $depth ?? ($isReply ? 1 : 0);
    // Every comment owns its own reply list, so a reply can be answered again
    // and the thread keeps its shape instead of collapsing to one level.
    $replyList = $replies[$comment->id] ?? collect();
    $indent = $depth < 3 ? 22 : 8;
@endphp
<div data-comment-id="{{ $comment->id }}" data-depth="{{ $depth }}" @if($isReply) data-is-reply @endif>
<div class="flex items-start gap-2 text-sm" style="background:var(--soft);border-radius:14px;padding:8px 10px">
    <img src="{{ $comment->user->avatarUrl() }}" class="w-6 h-6 rounded-full object-cover" alt="">
    <div class="flex-1">
        <a href="{{ route('profile.show', $comment->user) }}" class="font-bold {{ $comment->user->nameClass(auth()->user()) }}" style="color:var(--text)">{{ $comment->user->name }}</a>
        @if($comment->pinned_at)
            <span class="text-xs font-bold" style="color:var(--acc);display:inline-flex;align-items:center;gap:3px;margin-inline-start:6px"><x-icon name="pin" :size="12"/>{{ __('مثبت') }}</span>
        @endif
        @if($comment->audio)
            <audio controls preload="none" src="{{ $comment->audioUrl() }}" style="height:32px;max-width:220px;vertical-align:middle"></audio>
        @else
            <span style="color:var(--text)" data-comment-text>{!! $comment->linkedBody() !!}</span>
        @endif
        <div class="muted text-xs mt-1 flex items-center gap-3">
            <span>{{ $comment->created_at->diffForHumans() }}<span data-edited-mark>@if($comment->edited_at) · {{ __('معدّل') }}@endif</span></span>
            @auth
            <button type="button" data-reply-btn data-parent="{{ $comment->id }}" @if(auth()->id() !== $comment->user_id) data-mention="{{ $comment->user->username }}" @endif class="font-bold hover:opacity-70" title="{{ __('رد') }}" aria-label="{{ __('رد على التعليق') }}" style="display:inline-flex;align-items:center;gap:4px"><x-icon name="reply" :size="14"/>{{ __('رد') }}</button>
            @endauth
        </div>
        @include('partials.comment-reactions', ['comment' => $comment])
    </div>
    @if(auth()->id() === $comment->user_id && ! $comment->audio)
        <button type="button" data-comment-edit data-url="{{ route('comments.update', $comment) }}" data-body="{{ $comment->body }}" class="muted hover:opacity-70" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="edit" :size="14"/></button>
    @endif
    @auth
    @if(auth()->id() !== $comment->user_id)
        <button type="button" data-report-open data-report-url="{{ route('comments.report', $comment) }}" class="muted hover:opacity-70" title="{{ __('إبلاغ') }}" aria-label="{{ __('إبلاغ عن التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="flag" :size="14"/></button>
    @endif
    @endauth
    @if(auth()->id() === $post->user_id && ! $comment->parent_id)
        <form method="POST" action="{{ route('comments.pin', $comment) }}">
            @csrf
            <button class="hover:opacity-70" title="{{ $comment->pinned_at ? __('شيل التثبيت') : __('ثبت التعليق') }}" aria-label="{{ $comment->pinned_at ? __('شيل التثبيت') : __('ثبت التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none;color:{{ $comment->pinned_at ? 'var(--acc)' : 'var(--muted)' }}"><x-icon name="pin" :size="14"/></button>
        </form>
    @endif
    @if(auth()->id() === $comment->user_id || auth()->id() === $post->user_id || $post->moderatedBy(auth()->user()))
        <form method="POST" action="{{ route('comments.destroy', $comment) }}" data-comment-delete data-confirm="{{ __('تمسح التعليق؟') }}" data-confirm-text="{{ __('مش هتقدر ترجّعه تاني.') }}">
            @csrf @method('DELETE')
            <button class="muted hover:opacity-70" title="{{ __('مسح') }}" aria-label="{{ __('مسح التعليق') }}" style="width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;flex:none"><x-icon name="x" :size="15"/></button>
        </form>
    @endif
</div>
<div data-replies class="mt-1 space-y-1" style="margin-inline-start:{{ $indent }}px;@if($depth < 3)border-inline-start:2px solid var(--line);padding-inline-start:8px;@endif">
    @foreach($replyList as $reply)
        @include('partials.comment', ['comment' => $reply, 'post' => $post, 'isReply' => true, 'depth' => $depth + 1, 'replies' => $replies])
    @endforeach
    <form method="POST" action="{{ route('posts.comments.store', $post) }}" data-comment data-reply-form class="flex gap-2 items-center" hidden>
        @csrf
        <input type="hidden" name="parent_id" value="{{ $comment->id }}">
        <input name="body" placeholder="{{ __('اكتب ردك...') }}" class="flex-1 text-sm" style="border-radius:999px">
        <button class="ib grad" style="color:var(--onacc)" title="{{ __('رد') }}"><x-icon name="send" :size="18"/></button>
    </form>
</div>
</div>
