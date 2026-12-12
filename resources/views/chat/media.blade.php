@extends('layouts.app', ['title' => __('وسائط المحادثة').' - '.$partner->name])

@section('content')
<div class="space-y-3">
    <div class="flex items-center gap-2">
        <a href="{{ route('chat.show', $partner) }}" class="ib" style="width:36px;height:36px" title="{{ __('رجوع') }}" aria-label="{{ __('رجوع') }}"><x-icon name="chev-r" :size="16"/></a>
        <h2 class="text-xl font-bold flex items-center gap-2"><x-icon name="image" :size="22"/>{{ __('وسائط المحادثة') }}</h2>
    </div>

    <div class="glass p-4 flex items-center gap-3">
        <img src="{{ $partner->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
        <div class="min-w-0">
            <div class="font-bold truncate {{ $partner->nameClass(auth()->user()) }}">{{ $partner->name }}</div>
            <div class="muted text-xs">{{ __('الصور والفيديوهات اللي اتبعتت في المحادثة دي.') }}</div>
        </div>
        <span class="muted text-xs ms-auto">{{ $rows->count() }}</span>
    </div>

    @if($rows->isEmpty())
        <div class="glass p-8 text-center muted">{{ __('مفيش صور ولا فيديو في المحادثة دي لسه.') }}</div>
    @else
        <div class="grid grid-cols-3 gap-2">
            @foreach($rows as $message)
                @php
                    $isVideo = filled($message->video);
                    $thumb = $message->imageThumbUrl();
                    $full = $isVideo ? $message->videoUrl() : $message->imageUrl();
                @endphp
                <a href="{{ $full }}" target="_blank" rel="noopener"
                   class="glass glass-hover block relative overflow-hidden"
                   style="border-radius:14px;aspect-ratio:1/1"
                   title="{{ $isVideo ? __('فيديو') : __('صورة') }}">
                    @if($thumb)
                        <img src="{{ $thumb }}" alt="" style="width:100%;height:100%;object-fit:cover">
                    @else
                        <div class="w-full h-full flex items-center justify-center" style="color:var(--muted)">
                            <x-icon name="video" :size="26"/>
                        </div>
                    @endif
                    @if($isVideo)
                        <span class="absolute" style="inset-inline-start:6px;bottom:6px;background:rgba(0,0,0,.55);border-radius:999px;padding:2px 8px;font-size:.65rem;color:#fff">{{ __('فيديو') }}</span>
                    @endif
                </a>
            @endforeach
        </div>

        @if($more)
            <div class="text-center">
                <a href="{{ route('chat.media', ['user' => $partner, 'before' => $rows->last()->id]) }}" class="ab">
                    <x-icon name="down" :size="16"/>{{ __('شوف الأقدم') }}
                </a>
            </div>
        @endif
    @endif
</div>
@endsection
