@extends('layouts.app', ['title' => $highlight->title.' - '.__('وصال')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <a href="{{ route('profile.show', $profileUser) }}" class="shrink-0">
            <img src="{{ $profileUser->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover" alt="">
        </a>
        <div class="flex-1 min-w-0">
            <h2 class="font-bold truncate">{{ $highlight->title }}</h2>
            <p class="text-xs muted truncate">{{ $profileUser->name }} · {{ $stories->count() }} {{ __('ستوري') }}</p>
        </div>
        @if(auth()->id() === $profileUser->id)
            <form method="POST" action="{{ route('highlights.destroy', $highlight) }}" data-confirm="{{ __('تشيل الهايلايت؟') }}">
                @csrf @method('DELETE')
                <button class="ib" title="{{ __('مسح الهايلايت') }}"><x-icon name="trash" :size="18"/></button>
            </form>
        @endif
    </div>

    <div class="grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(140px,1fr))">
        @foreach($stories as $story)
            <article class="glass overflow-hidden" style="position:relative;aspect-ratio:9/14">
                @if($story->image)
                    <img src="{{ $story->imageThumbUrl() }}" data-full="{{ $story->imageUrl() }}" class="w-full h-full object-cover" alt="" loading="lazy" data-lightbox>
                @elseif($story->video)
                    <video src="{{ $story->videoUrl() }}" class="w-full h-full object-cover" playsinline muted controls preload="metadata"></video>
                @else
                    <div class="w-full h-full" style="background-image:linear-gradient(160deg,var(--ga),var(--gb))"></div>
                @endif

                @if($story->body)
                    <div style="position:absolute;inset-inline:0;bottom:0;padding:12px 10px 10px;background:linear-gradient(to top,rgba(0,0,0,.85),rgba(0,0,0,.35) 60%,transparent)">
                        <p class="text-sm" style="color:#fff!important;word-break:break-word;text-shadow:0 1px 2px rgba(0,0,0,.6)">{{ \Illuminate\Support\Str::limit($story->body, 70) }}</p>
                    </div>
                @endif
                @if(auth()->id() === $profileUser->id)
                    <form method="POST" action="{{ route('highlights.cover', $highlight) }}" style="position:absolute;top:6px;inset-inline-start:6px">
                        @csrf
                        <input type="hidden" name="story_id" value="{{ $story->id }}">
                        <button class="ib" style="width:30px;height:30px" title="{{ __('خليها الغلاف') }}" @if($highlight->cover()?->id === $story->id) disabled @endif><x-icon name="check" :size="16"/></button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
</div>
@endsection
