@foreach($messages as $message)
    <div class="flex {{ $message->sender_id === $me->id ? 'justify-end' : 'justify-start' }}">
        <div class="max-w-[75%] rounded-2xl px-4 py-2 {{ $message->sender_id === $me->id ? 'bg-teal-600 text-white' : 'bg-white border text-gray-800' }}">
            @if($message->image)
                <img src="{{ $message->imageUrl() }}" class="rounded-lg max-w-full mb-1" alt="">
            @endif
            @if($message->body)
                <div class="whitespace-pre-line">{{ $message->body }}</div>
            @endif
            <div class="text-[10px] mt-1 {{ $message->sender_id === $me->id ? 'text-teal-100' : 'text-gray-400' }}" dir="ltr">
                {{ $message->created_at->format('H:i') }}
                @if($message->sender_id === $me->id)
                    {{ $message->read_at ? '✓✓' : '✓' }}
                @endif
            </div>
        </div>
    </div>
@endforeach
