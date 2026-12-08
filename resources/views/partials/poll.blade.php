@php
    $pollOriginal = $post->original();
    $poll = $pollOriginal->poll;
    $pollMe = auth()->user();
    $myPollOption = $poll?->optionOf($pollMe);
    $pollTotal = $poll?->totalVotes() ?? 0;
    $pollClosed = $poll?->isClosed() ?? false;
    $showPollResults = $poll !== null && ($pollClosed || $myPollOption !== null || $pollMe === null);
@endphp

@if($poll)
    <div class="mb-3" data-poll-id="{{ $poll->id }}">
        @if($showPollResults)
            <div style="display:flex;flex-direction:column;gap:8px">
                @foreach($poll->options as $option)
                    @php
                        $optionVotes = $poll->votesFor($option->id);
                        $optionPercent = $pollTotal > 0 ? (int) round($optionVotes * 100 / $pollTotal) : 0;
                        $isMine = $myPollOption === $option->id;
                    @endphp
                    <div style="position:relative;overflow:hidden;border-radius:14px;border:1px solid {{ $isMine ? 'var(--acc)' : 'rgba(148,163,184,.35)' }}">
                        <div style="position:absolute;inset-inline-start:0;top:0;bottom:0;width:{{ $optionPercent }}%;background:rgba(129,140,248,.22)"></div>
                        <div style="position:relative;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px">
                            <span style="display:flex;align-items:center;gap:6px;min-width:0">
                                @if($isMine)<x-icon name="check" :size="14"/>@endif
                                <span style="word-break:break-word">{{ $option->label }}</span>
                            </span>
                            <span class="muted" style="font-variant-numeric:tabular-nums">{{ $optionPercent }}%</span>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div style="display:flex;flex-direction:column;gap:8px">
                @foreach($poll->options as $option)
                    <form method="POST" action="{{ route('posts.poll.vote', $pollOriginal) }}">
                        @csrf
                        <input type="hidden" name="option" value="{{ $option->id }}">
                        <button type="submit" style="width:100%;text-align:start;border-radius:14px;border:1px solid rgba(148,163,184,.35);padding:10px 12px;background:transparent;color:inherit;cursor:pointer">{{ $option->label }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        <div class="text-xs muted" style="margin-top:8px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <x-icon name="chart" :size="14"/>
            <span>{{ trans_choice('مفيش أصوات|صوت واحد|صوتين|:count أصوات|:count صوت|:count صوت', $pollTotal, ['count' => $pollTotal]) }}</span>
            @if($poll->ends_at)
                <span>·</span>
                <span>{{ $pollClosed ? __('الاستطلاع قفل') : __('ينقضي :time', ['time' => $poll->ends_at->diffForHumans()]) }}</span>
            @endif
            @if($myPollOption !== null && ! $pollClosed)
                <span>·</span>
                <span>{{ __('تقدر تغيّر صوتك') }}</span>
            @endif
        </div>
    </div>
@endif
