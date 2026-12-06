@extends('layouts.app', ['title' => __('أرشيف الستوريات')])

@section('content')
<div class="space-y-4">
    <div class="glass p-4 flex items-center gap-3">
        <span class="ib" style="width:38px;height:38px"><x-icon name="archive" :size="20"/></span>
        <div class="flex-1">
            <h2 class="font-bold">{{ __('أرشيف الستوريات') }}</h2>
            <p class="text-xs muted">{{ __('الستوريات اللي خلصت مدتها (24 ساعة) بتيجي هنا، ومحدش بيشوفها غيرك.') }}</p>
        </div>
        <span class="text-xs muted" style="white-space:nowrap">{{ $stories->count() }} {{ __('ستوري') }}</span>
    </div>

    @if($stories->isEmpty())
        <div class="glass p-10 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="archive" :size="26"/></div>
            <div class="font-bold mb-1">{{ __('مفيش ستوريات مؤرشفة لسه.') }}</div>
            <div class="text-sm muted mb-5">{{ __('أي ستوري تعدي 24 ساعة هتلاقيها هنا.') }}</div>
            <a href="{{ route('feed') }}" class="btn"><x-icon name="home" :size="18"/>{{ __('رجوع للرئيسية') }}</a>
        </div>
    @else
        {{-- One form for the whole page: tick a few stories, name the highlight,
             and it lands on the profile. The per-story delete uses formaction so
             no form ends up nested inside another. --}}
        <form method="POST" action="{{ route('highlights.store') }}" class="glass p-4 space-y-3" id="highlight-form">
            @csrf
            <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
                <input name="title" maxlength="40" required class="input flex-1" placeholder="{{ __('اسم الهايلايت (مثلاً: رحلات)') }}" aria-label="{{ __('اسم الهايلايت') }}">
                <button class="btn" type="submit"><x-icon name="plus" :size="18"/>{{ __('اعمل هايلايت') }}</button>
            </div>
            <p class="text-xs muted">{{ __('علّم على الستوريات اللي عايزها، والهايلايت هيفضل على بروفايلك مش بيختفي.') }}</p>

            <div class="grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(140px,1fr))">
                @foreach($stories as $story)
                    <article class="glass overflow-hidden" style="position:relative;aspect-ratio:9/14">
                        @if($story->image)
                            <img src="{{ $story->imageThumbUrl() }}" data-full="{{ $story->imageUrl() }}" class="w-full h-full object-cover" alt="" loading="lazy" data-lightbox>
                        @else
                            <div class="w-full h-full" style="background-image:linear-gradient(160deg,var(--ga),var(--gb))"></div>
                        @endif

                        <div style="position:absolute;inset-inline:0;bottom:0;padding:12px 10px 10px;background:linear-gradient(to top,rgba(0,0,0,.85),rgba(0,0,0,.35) 60%,transparent)">
                            @if($story->body)
                                <p class="text-sm" style="color:#fff!important;word-break:break-word;text-shadow:0 1px 2px rgba(0,0,0,.6)">{{ \Illuminate\Support\Str::limit($story->body, 70) }}</p>
                            @endif
                            <span class="text-[10px]" style="color:rgba(255,255,255,.9)!important">{{ $story->created_at->diffForHumans() }}</span>
                        </div>

                        <label class="ib" style="position:absolute;top:8px;inset-inline-start:8px;width:34px;height:34px;background:rgba(0,0,0,.45);color:#fff;cursor:pointer" title="{{ __('اختار للهايلايت') }}">
                            <input type="checkbox" name="stories[]" value="{{ $story->id }}" style="width:18px;height:18px;accent-color:var(--ga)">
                        </label>

                        <button class="ib" formaction="{{ route('stories.destroy', $story) }}" formmethod="post" name="_method" value="DELETE"
                                style="position:absolute;top:8px;inset-inline-end:8px;width:34px;height:34px;background:rgba(0,0,0,.45);color:#fff"
                                title="{{ __('مسح') }}" onclick="return confirm('{{ __('تمسح الستوري؟') }}')"><x-icon name="trash" :size="15"/></button>
                    </article>
                @endforeach
            </div>
        </form>
    @endif
</div>
@endsection
