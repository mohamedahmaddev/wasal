@php
    // Reactions on a comment: the chips people already picked, plus a small
    // picker for anyone signed in. Each tap posts back to the same page.
    $reactionCounts = $comment->reactions->groupBy('emoji')->map->count()->sortDesc();
    $mine = $comment->reactions->where('user_id', auth()->id())->pluck('emoji')->all();
    $choices = ['❤️', '👏', '😂', '😮', '😢'];
@endphp
@if($reactionCounts->isNotEmpty() || auth()->check())
    <div class="mt-1 flex flex-wrap items-center gap-1" data-comment-reactions>
        @foreach($reactionCounts as $emoji => $count)
            <form method="POST" action="{{ route('comments.react', $comment) }}">
                @csrf
                <input type="hidden" name="emoji" value="{{ $emoji }}">
                <button type="submit" class="px-2" style="border-radius:999px;font-size:.78rem;line-height:1.4;background:var(--soft);border:1px solid {{ in_array($emoji, $mine, true) ? 'var(--acc)' : 'var(--line)' }};color:var(--text)" title="{{ __('تفاعل') }}" aria-label="{{ __('تفاعل') }} {{ $emoji }}">{{ $emoji }} {{ $count }}</button>
            </form>
        @endforeach
        @auth
            @php $remaining = array_values(array_diff($choices, $reactionCounts->keys()->all())); @endphp
            @if($remaining)
                <details style="position:relative;display:inline-block">
                    <summary class="muted" style="cursor:pointer;list-style:none;font-size:.78rem;padding:2px 8px;border-radius:999px;border:1px solid var(--line);background:var(--soft)" title="{{ __('ضيف تفاعل') }}" aria-label="{{ __('ضيف تفاعل') }}">＋</summary>
                    <div class="glass flex items-center gap-1" style="position:absolute;z-index:20;margin-top:4px;padding:4px;border-radius:999px">
                        @foreach($remaining as $emoji)
                            <form method="POST" action="{{ route('comments.react', $comment) }}">
                                @csrf
                                <input type="hidden" name="emoji" value="{{ $emoji }}">
                                <button type="submit" style="font-size:.95rem;line-height:1" title="{{ __('تفاعل') }}" aria-label="{{ __('تفاعل') }} {{ $emoji }}">{{ $emoji }}</button>
                            </form>
                        @endforeach
                    </div>
                </details>
            @endif
        @endauth
    </div>
@endif
