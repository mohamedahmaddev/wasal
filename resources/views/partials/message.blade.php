<div class="flex {{ $message->sender_id === $me->id ? 'justify-end' : 'justify-start' }}" data-msg-id="{{ $message->id }}"@if($message->client_id) data-client-id="{{ $message->client_id }}"@endif>
    <div class="bubble {{ $message->sender_id === $me->id ? 'me' : '' }}">
        @if($message->image)
            <img src="{{ $message->imageThumbUrl() ?? $message->imageUrl() }}" data-full="{{ $message->imageUrl() }}" class="rounded-2xl max-w-full mb-1" alt="" data-lightbox>
        @endif
        @if($message->kind === 'voice' && $message->audio)
            <audio controls preload="none" src="{{ $message->audioUrl() }}" style="max-width:220px;height:36px"></audio>
        @elseif($message->kind === 'like')
            <div style="font-size:26px;line-height:1.1">👍</div>
        @elseif($message->body)
            <div class="whitespace-pre-line">{{ $message->body }}</div>
        @endif
        <div class="text-[10px] mt-1 opacity-70 flex items-center gap-1" dir="ltr">
            {{ $message->created_at->format('H:i') }}
            @if($message->sender_id === $me->id)
                {{ $message->read_at ? '✓✓' : '✓' }}
            @endif
        </div>
    </div>
</div>
