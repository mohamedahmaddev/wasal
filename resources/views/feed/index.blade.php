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
                    <details id="pollbox">
                        <summary class="ib cursor-pointer" style="width:auto;padding:0 10px;gap:6px" title="{{ __('استطلاع') }}"><x-icon name="chart" :size="18"/><span class="text-xs">{{ __('استطلاع') }}</span></summary>
                        <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px">
                            @for($option = 1; $option <= 4; $option++)
                                <input type="text" name="poll_options[]" maxlength="80" placeholder="{{ $option <= 2 ? __('اختيار :n (مطلوب)', ['n' => $option]) : __('اختيار :n (اختياري)', ['n' => $option]) }}" style="border-radius:14px">
                            @endfor
                            <label class="text-xs muted" style="display:flex;align-items:center;gap:8px">{{ __('الاستطلاع ينتهي') }}
                                <input type="datetime-local" name="poll_ends_at" style="border-radius:12px">
                            </label>
                        </div>
                    </details>
                    <button class="btn" style="padding:.6rem 1.3rem"><x-icon name="send" :size="18"/>{{ __('انشر') }}</button>
                </div>
            </div>
        </form>
    </div>

    @include('partials.first-steps')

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
