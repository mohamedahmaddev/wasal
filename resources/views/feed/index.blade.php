@extends('layouts.app', ['title' => __('الرئيسية - وصال')])

@section('content')
<div class="space-y-5">
    @include('partials.stories')

    <div class="glass p-4" id="compose">
        <form method="POST" action="{{ route('posts.store') }}" enctype="multipart/form-data" class="flex items-start gap-3">
            @csrf
            <img src="{{ auth()->user()->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover mt-1" alt="">
            <div class="flex-1 min-w-0">
                <textarea data-mentions name="body" rows="2" required placeholder="{{ __('بتفكر في إيه يا :name؟', ['name' => auth()->user()->name]) }}" class="w-full resize-none" style="border-radius:20px">{{ old('body', \App\Models\PostDraft::where('user_id', auth()->id())->value('body')) }}</textarea>
                <p class="text-xs muted" id="draft-note" style="margin:0 0 4px;display:none"><x-icon name="check" :size="12"/> {{ __('المسودة اتحفظت') }}</p>
                <p class="text-xs muted" style="margin:0 0 6px">{{ __('اكتب @اسم_المستخدم عشان تذكر حد') }}</p>
                <div class="flex items-center justify-between mt-2">
                    <label class="ib cursor-pointer" title="{{ __('صورة') }}" id="imglabel"><x-icon name="image" :size="20"/>
                        <input type="file" name="image" accept="image/*" class="hidden" onchange="document.getElementById('imglabel').classList.add('grad')">
                    </label>
                    @include('partials.poll-composer')
                    <button class="btn" style="padding:.6rem 1.3rem"><x-icon name="send" :size="18"/>{{ __('انشر') }}</button>
                </div>
            </div>
        </form>
    </div>

    @include('partials.first-steps')

    @if(!empty($nextEvent))
        <a href="{{ route('events.show', $nextEvent) }}" class="glass p-3 flex items-center gap-3" data-next-event="{{ $nextEvent->id }}">
            <span class="ib shrink-0" style="width:42px;height:42px"><x-icon name="clock" :size="20"/></span>
            <div class="min-w-0 flex-1">
                <div class="text-xs muted">{{ __('أقرب مناسبة') }}</div>
                <div class="font-semibold truncate">{{ $nextEvent->title }}</div>
                <div class="text-xs muted">
                    {{ $nextEvent->starts_at->translatedFormat('D j M · g:i A') }}
                    @if($nextEvent->startsIn()) · <span style="color:var(--acc)">{{ $nextEvent->startsIn() }}</span> @endif
                </div>
            </div>
            <x-icon name="chev-l" :size="16"/>
        </a>
    @endif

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
        @if(($suggest ?? collect())->count())
            <div class="glass p-4">
                <h3 class="font-bold mb-2 flex items-center gap-2"><x-icon name="users" :size="18"/>{{ __('ابدأ بمتابعة ناس') }}</h3>
                @foreach($suggest as $s)
                    <div class="flex items-center gap-3 py-2">
                        <a href="{{ route('profile.show', $s) }}" class="flex items-center gap-3 min-w-0 flex-1">
                            <img src="{{ $s->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                            <div class="min-w-0"><div class="text-sm font-semibold truncate">{{ $s->name }}</div><div class="text-xs muted truncate" dir="ltr">{{ '@'.$s->username }}</div></div>
                        </a>
                        <form method="POST" data-follow action="{{ route('users.follow', $s) }}">@csrf<button class="ib" data-icon style="width:34px;height:34px" title="{{ __('متابعة') }}"><x-icon name="plus" :size="16"/></button></form>
                    </div>
                @endforeach
            </div>
        @endif
    @endforelse

    {{ $posts->withQueryString()->links() }}

    @if($posts->isNotEmpty())
        @if(($suggest ?? collect())->count())
            <div class="glass p-4" data-suggest-people>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-bold flex items-center gap-2"><x-icon name="users" :size="18"/>{{ __('ناس ممكن تعرفهم') }}</h3>
                    <a href="{{ route('people') }}" class="text-xs" style="color:var(--acc)">{{ __('كل الناس') }}</a>
                </div>
                @foreach($suggest as $s)
                    <div class="flex items-center gap-3 py-2">
                        <a href="{{ route('profile.show', $s) }}" class="flex items-center gap-3 min-w-0 flex-1">
                            <img src="{{ $s->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                            <div class="min-w-0"><div class="text-sm font-semibold truncate">{{ $s->name }}</div><div class="text-xs muted truncate" dir="ltr">{{ '@'.$s->username }}</div></div>
                        </a>
                        <form method="POST" data-follow action="{{ route('users.follow', $s) }}">@csrf<button class="ib" data-icon style="width:34px;height:34px" title="{{ __('متابعة') }}"><x-icon name="plus" :size="16"/></button></form>
                    </div>
                @endforeach
            </div>
        @endif

        @if(($trending ?? collect())->isNotEmpty())
            <div class="glass p-4" data-feed-trending>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-bold flex items-center gap-2"><x-icon name="sparkles" :size="18"/>{{ __('الترند دلوقتي') }}</h3>
                    <a href="{{ route('hashtags.index') }}" class="text-xs" style="color:var(--acc)">{{ __('كل الهاشتاجات') }}</a>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach($trending as $tag)
                        <a href="{{ route('hashtags.show', $tag) }}" class="glass px-3 py-1.5 text-xs" style="border-radius:999px" data-feed-tag="{{ $tag->name }}">#{{ $tag->name }} · {{ $tag->posts_count }}</a>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
</div>
<script>
(function () {
    var box = document.querySelector('#compose textarea[name=body]');
    if (!box) return;
    var token = document.querySelector('#compose input[name=_token]').value;
    var note = document.getElementById('draft-note');
    var timer = null;
    box.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            fetch(@json(route('draft.save')), {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: JSON.stringify({body: box.value})
            }).then(function (r) { if (r.ok && note) note.style.display = box.value.trim() ? '' : 'none'; });
        }, 1200);
    });
})();
</script>
@endsection
