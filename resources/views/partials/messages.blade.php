@foreach($messages as $message)
    <div class="flex {{ $message->sender_id === $me->id ? 'justify-end' : 'justify-start' }}" data-msg-id="{{ $message->id }}">
        <div class="bubble {{ $message->sender_id === $me->id ? 'me' : '' }}">
            @if($message->image)
                <img src="{{ $message->imageUrl() }}" class="rounded-2xl max-w-full mb-1" alt="">
            @endif
            @if($message->body)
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
@endforeach
