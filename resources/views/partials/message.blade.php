@php
    $mine = $message->sender_id === $me->id;
    $deleted = (bool) $message->deleted_at;
    $groups = $message->reactions->groupBy('emoji');
    $myEmoji = optional($message->reactions->firstWhere('user_id', $me->id))->emoji;
@endphp
<div class="msg-row flex {{ $mine ? 'justify-end' : 'justify-start' }}" data-msg-id="{{ $message->id }}" data-rev="{{ $message->updated_at?->timestamp ?? 0 }}" data-mine="{{ $mine ? 1 : 0 }}"@if($deleted) data-deleted="1"@endif @if($message->client_id) data-client-id="{{ $message->client_id }}"@endif>
    <span class="sel-dot" aria-hidden="true"></span>
    <div class="bubble {{ $mine ? 'me' : '' }}" data-bubble>
        @if($deleted)
            <div class="italic opacity-70 text-sm">🚫 {{ __('رسالة اتمسحت') }}</div>
        @else
            @if($message->reply_to_id)
                @php $quoted = $message->replyTo; @endphp
                <a href="#" class="reply-quote" data-goto="{{ $message->reply_to_id }}">
                    <b>{{ $quoted ? ($quoted->sender_id === $me->id ? __('انت') : ($quoted->sender?->name ?? '')) : '' }}</b>
                    <span>{{ $quoted ? $quoted->snippet() : __('رسالة اتمسحت') }}</span>
                </a>
            @endif
            @if($message->forwarded_from_id)
                <div class="text-[11px] mb-1 opacity-70">↪ {{ __('محوّلة من :name', ['name' => $message->forwardedFrom?->sender?->name ?? '']) }}</div>
            @endif
            @if($message->image)
                <img src="{{ $message->imageThumbUrl() ?? $message->imageUrl() }}" data-full="{{ $message->imageUrl() }}" class="rounded-2xl max-w-full mb-1" alt="{{ trim(strip_tags((string) $message->body)) !== '' ? trim(strip_tags((string) $message->body)) : __('صورة في المحادثة') }}" data-lightbox>
            @endif
            @if($message->kind === 'voice' && $message->audio)
                <audio controls preload="none" src="{{ $message->audioUrl() }}" style="max-width:220px;height:36px"></audio>
            @elseif($message->kind === 'like')
                <div style="font-size:26px;line-height:1.1">👍</div>
            @elseif($message->body)
                <div class="whitespace-pre-line">{{ $message->body }}</div>
            @endif
        @endif
        <div class="text-[10px] mt-1 opacity-70 flex items-center gap-1" dir="ltr">
            @if($message->edited_at && ! $deleted)<span data-edited>{{ __('معدّل') }}</span>@endif
            {{ $message->created_at->format('H:i') }}
            @if($mine && ! $deleted)
                {{ $message->read_at ? '✓✓' : '✓' }}
            @endif
        </div>
        @if($groups->isNotEmpty())
            <div class="rx-row" data-rx-row>
                @foreach($groups as $emoji => $rows)
                    <button type="button" class="rx-chip {{ $myEmoji === $emoji ? 'mine' : '' }}" data-rx="{{ $emoji }}">{{ $emoji }}@if($rows->count() > 1)<i>{{ $rows->count() }}</i>@endif</button>
                @endforeach
            </div>
        @endif
    </div>
</div>
