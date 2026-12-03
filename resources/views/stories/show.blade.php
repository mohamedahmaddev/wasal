@extends('layouts.app', ['title' => __('ستوريات').' '.$profileUser->name])

@section('content')
@if($stories->isEmpty())
    <div class="glass p-10 text-center">
        <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:var(--soft);color:var(--muted)"><x-icon name="image" :size="26"/></div>
        <div class="font-bold mb-1">{{ __('مفيش ستوريات لسه.') }}</div>
        <div class="muted text-sm mb-5">{{ __('الستوريات بتختفي بعد 24 ساعة.') }}</div>
        <a href="{{ route('profile.show', $profileUser) }}" class="ab">{{ __('رجوع للبروفايل') }}</a>
    </div>
@else
<div class="story-viewer {{ $isAr ? 'rtl' : 'ltr' }}" id="storyViewer">
    <div class="story-frame">
        <div class="story-progress">
            @foreach($stories as $story)
                <span class="seg"><i></i></span>
            @endforeach
        </div>

        <div class="story-head">
            <a href="{{ route('profile.show', $profileUser) }}">
                <img src="{{ $profileUser->avatarUrl() }}" alt="">
                <span class="nm">{{ $profileUser->name }}</span>
                <span class="tm" id="storyTime">{{ $stories->first()->created_at->diffForHumans() }}</span>
            </a>
            <a href="{{ route('feed') }}" class="story-x" title="{{ __('قفل') }}"><x-icon name="x" :size="18"/></a>
        </div>

        <div class="story-track" id="storyTrack">
            @foreach($stories as $story)
                <section class="story-slide" data-time="{{ $story->created_at->diffForHumans() }}">
                    @if($story->image)
                        <img src="{{ $story->imageUrl() }}" alt="">
                    @else
                        <div class="story-plain" style="background-image:linear-gradient(160deg,var(--ga),var(--gb))"></div>
                    @endif
                    @if($story->body)
                        <div class="story-caption">{{ $story->body }}</div>
                    @endif
                    <button type="button" class="story-tap prev" data-dir="-1" aria-label="{{ __('السابق') }}"></button>
                    <button type="button" class="story-tap next" data-dir="1" aria-label="{{ __('التالي') }}"></button>
                    @if(auth()->id() === $story->user_id)
                        <form method="POST" action="{{ route('stories.destroy', $story) }}" class="story-del" data-confirm="{{ __('تمسح الستوري؟') }}">
                            @csrf @method('DELETE')
                            <button class="story-del-btn" title="{{ __('مسح') }}"><x-icon name="trash" :size="16"/></button>
                        </form>
                    @endif
                </section>
            @endforeach
        </div>

        <button type="button" class="story-arrow prev" data-dir="-1" aria-label="{{ __('السابق') }}"><x-icon :name="$isAr ? 'chev-r' : 'chev-l'" :size="18"/></button>
        <button type="button" class="story-arrow next" data-dir="1" aria-label="{{ __('التالي') }}"><x-icon :name="$isAr ? 'chev-l' : 'chev-r'" :size="18"/></button>
    </div>
    <div class="story-hint muted">{{ __('دوس على جنب الستوري تتنقل') }}</div>
</div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var track = document.getElementById('storyTrack');
    if (!track) return;
    var slides = [].slice.call(track.children);
    var segs = [].slice.call(document.querySelectorAll('.story-progress .seg i'));
    var timeEl = document.getElementById('storyTime');
    var idx = 0;

    var DURATION = 6000;          // one story stays up for six seconds
    var raf = null;
    var startedAt = 0;

    function paint(i) {
        idx = Math.max(0, Math.min(slides.length - 1, i));
        segs.forEach(function (s, n) { s.style.width = n < idx ? '100%' : '0%'; });
        if (timeEl && slides[idx]) timeEl.textContent = slides[idx].dataset.time || '';
        restartTimer();
    }

    // Stories move on their own, the way they do on every other app: the active
    // segment fills over six seconds and the next one opens.
    function restartTimer() {
        if (raf) cancelAnimationFrame(raf);
        raf = null;
        startedAt = 0;

        if (! segs[idx] || document.hidden) return;

        function step(ts) {
            if (! startedAt) startedAt = ts;

            var progress = Math.min(1, (ts - startedAt) / DURATION);
            segs[idx].style.width = (progress * 100) + '%';

            if (progress >= 1) {
                if (idx < slides.length - 1) {
                    go(idx + 1);
                } else {
                    segs[idx].style.width = '100%';
                }
                return;
            }

            raf = requestAnimationFrame(step);
        }

        raf = requestAnimationFrame(step);
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            if (raf) cancelAnimationFrame(raf);
            raf = null;
        } else {
            restartTimer();
        }
    });

    function go(i) {
        paint(i);
        slides[idx].scrollIntoView({behavior: 'smooth', block: 'nearest', inline: 'center'});
    }

    track.addEventListener('scroll', function () {
        var mid = track.getBoundingClientRect().left + track.clientWidth / 2;
        var best = 0, dist = Infinity;
        slides.forEach(function (s, n) {
            var r = s.getBoundingClientRect();
            var d = Math.abs(r.left + r.width / 2 - mid);
            if (d < dist) { dist = d; best = n; }
        });
        if (best !== idx) paint(best);
    }, {passive: true});

    document.querySelectorAll('.story-tap, .story-arrow').forEach(function (b) {
        b.addEventListener('click', function () { go(idx + parseInt(b.dataset.dir, 10)); });
    });

    document.addEventListener('keydown', function (e) {
        var fwd = e.key === 'ArrowLeft' ? 1 : e.key === 'ArrowRight' ? -1 : 0;
        if (fwd) go(idx + fwd);
    });

    paint(0);
})();
</script>
@endpush
