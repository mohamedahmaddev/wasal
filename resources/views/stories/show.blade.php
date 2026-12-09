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
                <section class="story-slide" data-id="{{ $story->id }}" data-time="{{ $story->created_at->diffForHumans() }}">
                    @if($story->image)
                        <img src="{{ $story->imageUrl() }}" alt="">
                    @else
                        <div class="story-plain" style="background-image:linear-gradient(160deg,var(--ga),var(--gb))"></div>
                    @endif
                    @if($story->body)
                        <div class="story-caption" style="bottom:{{ auth()->id() === $story->user_id ? 66 : 128 }}px">{{ $story->body }}</div>
                    @endif
                    <button type="button" class="story-tap prev" data-dir="-1" aria-label="{{ __('السابق') }}"></button>
                    <button type="button" class="story-tap next" data-dir="1" aria-label="{{ __('التالي') }}"></button>
                    @if(auth()->id() === $story->user_id)
                        <form method="POST" action="{{ route('stories.destroy', $story) }}" class="story-del" data-confirm="{{ __('تمسح الستوري؟') }}">
                            @csrf @method('DELETE')
                            <button class="story-del-btn" title="{{ __('مسح') }}"><x-icon name="trash" :size="16"/></button>
                        </form>
                        <button type="button" class="story-views" data-story="{{ $story->id }}"
                                style="position:absolute;bottom:16px;left:50%;transform:translateX(-50%);z-index:7;display:inline-flex;gap:7px;align-items:center;background:rgba(0,0,0,.45);border:1px solid rgba(255,255,255,.22);color:#fff;border-radius:999px;padding:8px 15px;font-size:13px;cursor:pointer">
                            <x-icon name="users" :size="16"/>
                            <span>{{ $story->views_count ?? 0 }} {{ __('مشاهدة') }}</span>
                        </button>
                    @else
                        {{-- One tap says more than typing, and the owner sees it next to the reply. --}}
                        <div class="story-react" style="position:absolute;left:10px;right:10px;bottom:72px;z-index:7;display:flex;gap:6px;justify-content:center">
                            @foreach(['❤️', '😂', '😮', '😢', '👏'] as $emoji)
                                <form method="POST" action="{{ route('stories.react', $story) }}">
                                    @csrf
                                    <input type="hidden" name="emoji" value="{{ $emoji }}">
                                    <button type="submit" aria-label="{{ __('تفاعل مع الستوري') }}"
                                            style="background:rgba(0,0,0,.45);border:1px solid rgba(255,255,255,.22);border-radius:999px;padding:5px 9px;font-size:16px;line-height:1.1;cursor:pointer">{{ $emoji }}</button>
                                </form>
                            @endforeach
                        </div>
                        <form method="POST" action="{{ route('stories.reply', $story) }}" class="story-reply"
                              style="position:absolute;left:10px;right:10px;bottom:14px;z-index:7;display:flex;gap:8px">
                            @csrf
                            <input name="body" required maxlength="500" placeholder="{{ __('اكتب رد على الستوري...') }}"
                                   style="flex:1;min-width:0;background:rgba(0,0,0,.42);border:1px solid rgba(255,255,255,.3);border-radius:999px;padding:11px 16px;color:#fff;font-size:14px;outline:none">
                            <button type="submit" title="{{ __('إرسال') }}"
                                    style="flex:0 0 auto;width:44px;height:44px;border:0;border-radius:999px;background:var(--ga,#7c5cff);color:#fff;display:grid;place-items:center;cursor:pointer">
                                <x-icon name="send" :size="18"/>
                            </button>
                        </form>
                    @endif
                </section>
            @endforeach
        </div>

        <button type="button" class="story-arrow prev" data-dir="-1" aria-label="{{ __('السابق') }}"><x-icon :name="$isAr ? 'chev-r' : 'chev-l'" :size="18"/></button>
        <button type="button" class="story-arrow next" data-dir="1" aria-label="{{ __('التالي') }}"><x-icon :name="$isAr ? 'chev-l' : 'chev-r'" :size="18"/></button>
    </div>
    <div class="story-hint muted">{{ __('دوس على جنب الستوري تتنقل') }}</div>

    <div id="storyViewers" style="display:none;position:fixed;inset:0;z-index:60;align-items:flex-end;background:rgba(0,0,0,.55)">
        <div style="width:100%;max-height:64vh;overflow:auto;background:var(--card,#17181d);border-radius:22px 22px 0 0;padding:16px 16px 22px">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
                <strong id="storyViewersTitle">{{ __('اللي شافوا الستوري') }}</strong>
                <button type="button" id="storyViewersClose" style="background:none;border:0;color:var(--muted,#aaa);cursor:pointer;padding:6px"><x-icon name="x" :size="18"/></button>
            </div>
            <div id="storyViewersList" class="muted" style="font-size:14px">{{ __('بيتحمّل...') }}</div>
        </div>
    </div>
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

    var CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    // The owner only sees a count, so the player tells the server what was seen.
    function markSeen(i) {
        var slide = slides[i];
        if (!slide || !slide.dataset.id) return;
        fetch('/stories/' + slide.dataset.id + '/view', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'},
            credentials: 'same-origin'
        }).catch(function () {});
    }

    function paint(i) {
        idx = Math.max(0, Math.min(slides.length - 1, i));
        segs.forEach(function (s, n) { s.style.width = n < idx ? '100%' : '0%'; });
        if (timeEl && slides[idx]) timeEl.textContent = slides[idx].dataset.time || '';
        markSeen(idx);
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

    // Who watched: the owner taps the count under their own story.
    var viewersBox = document.getElementById('storyViewers');
    var viewersList = document.getElementById('storyViewersList');
    var LOADING = @json(__('بيتحمّل...'));
    var FAILED = @json(__('مش قادر أجيب الليستة دلوقتي.'));
    var EMPTY = @json(__('لسه محدش شافها.'));

    function closeViewers() {
        if (viewersBox) viewersBox.style.display = 'none';
    }

    document.querySelectorAll('.story-views').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!viewersBox || !viewersList) return;
            viewersBox.style.display = 'flex';
            viewersList.textContent = LOADING;

            fetch('/stories/' + btn.dataset.story + '/viewers', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) { viewersList.textContent = FAILED; return; }
                    if (!d.data.length) { viewersList.textContent = EMPTY; return; }
                    viewersList.textContent = '';
                    d.data.forEach(function (v) {
                        var row = document.createElement('a');
                        row.href = '/' + v.username;
                        row.style.cssText = 'display:flex;align-items:center;gap:10px;padding:8px 0;color:inherit;text-decoration:none';
                        var img = document.createElement('img');
                        img.src = v.avatar || '';
                        img.alt = '';
                        img.style.cssText = 'width:38px;height:38px;border-radius:50%;object-fit:cover;background:var(--soft,#26272e)';
                        var box = document.createElement('div');
                        var nm = document.createElement('div');
                        nm.textContent = v.name || v.username;
                        nm.style.fontWeight = '700';
                        var tm = document.createElement('div');
                        tm.textContent = v.at || '';
                        tm.className = 'muted';
                        tm.style.fontSize = '12px';
                        box.appendChild(nm); box.appendChild(tm);
                        row.appendChild(img); row.appendChild(box);
                        if (v.reaction) {
                            var em = document.createElement('span');
                            em.textContent = v.reaction;
                            em.style.cssText = 'margin-inline-start:auto;font-size:18px';
                            row.appendChild(em);
                        }
                        viewersList.appendChild(row);
                    });
                })
                .catch(function () { viewersList.textContent = FAILED; });
        });
    });

    if (viewersBox) viewersBox.addEventListener('click', function (e) { if (e.target === viewersBox) closeViewers(); });
    var viewersClose = document.getElementById('storyViewersClose');
    if (viewersClose) viewersClose.addEventListener('click', closeViewers);

    paint(0);
})();
</script>
@endpush
