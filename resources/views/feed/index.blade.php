@extends('layouts.app', ['title' => __('الرئيسية - وصال')])

@section('content')
<div class="space-y-5">
    @include('partials.stories')

    <div class="glass p-4" id="compose">
        <form method="POST" action="{{ route('posts.store') }}" enctype="multipart/form-data" class="flex items-start gap-3">
            @csrf
            <img src="{{ auth()->user()->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover mt-1" alt="">
            <div class="flex-1 min-w-0">
                <textarea data-mentions name="body" rows="2" required placeholder="{{ __('بتفكر في إيه يا :name؟', ['name' => auth()->user()->name]) }}" class="w-full resize-none" style="border-radius:20px"></textarea>
                <p class="text-xs muted" style="margin:0 0 6px">{{ __('اكتب @اسم_المستخدم عشان تذكر حد') }}</p>
                <div class="flex items-center justify-between mt-2">
                    <label class="ib cursor-pointer" title="{{ __('صورة') }}" id="imglabel"><x-icon name="image" :size="20"/>
                        <input type="file" name="image" accept="image/*" class="hidden" onchange="document.getElementById('imglabel').classList.add('grad')">
                    </label>
                    <button class="btn" style="padding:.6rem 1.3rem"><x-icon name="send" :size="18"/>{{ __('انشر') }}</button>
                </div>
            </div>
        </form>
    </div>

    <div class="flex items-center gap-2" role="tablist" aria-label="{{ __('ترتيب الفيد') }}">
        <a href="{{ route('feed') }}" class="ab {{ ($sort ?? 'top') === 'top' ? 'grad' : '' }}" role="tab" aria-selected="{{ ($sort ?? 'top') === 'top' ? 'true' : 'false' }}">
            <x-icon name="sparkles" :size="16"/>{{ __('الأهم ليك') }}
        </a>
        <a href="{{ route('feed', ['sort' => 'latest']) }}" class="ab {{ ($sort ?? 'top') === 'latest' ? 'grad' : '' }}" role="tab" aria-selected="{{ ($sort ?? 'top') === 'latest' ? 'true' : 'false' }}">
            <x-icon name="clock" :size="16"/>{{ __('الأحدث') }}
        </a>
    </div>

    @forelse($posts as $post)
        @include('partials.post', ['post' => $post])
    @empty
        <div class="glass p-8 text-center muted">
            <x-icon name="compass" :size="40" class="mx-auto mb-3"/>
            {{ __('الفيد فاضي لسه.') }}
            <a href="{{ route('explore') }}" class="font-bold" style="color:var(--acc)">{{ __('استكشاف') }}</a>
        </div>
    @endforelse

    {{ $posts->withQueryString()->links() }}
</div>
@endsection
