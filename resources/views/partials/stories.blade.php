<div class="glass p-4">
    <div class="flex gap-4 overflow-x-auto pb-1">
        <div class="flex flex-col items-center gap-1 shrink-0">
            <form method="POST" action="{{ route('stories.store') }}" enctype="multipart/form-data" id="story-form">
                @csrf
                <input type="hidden" name="audience" id="story-audience" value="{{ auth()->user()->story_privacy === 'followers' ? 'followers' : 'everyone' }}">
                <input type="hidden" name="body" id="story-body" value="">
                <label class="cursor-pointer block relative">
                    <span class="add-story"><x-icon name="plus" :size="24"/></span>
                    <input type="file" name="image" accept="image/*" class="hidden" data-story-input>
                </label>
            </form>
            <span class="text-xs muted">{{ __('ضيف ستوري') }}</span>
        </div>

        @foreach($stories as $userStories)
            @if($userStories->first()->user->id !== auth()->id())
                <a href="{{ route('stories.show', $userStories->first()->user) }}" class="flex flex-col items-center gap-1 shrink-0">
                    <span class="ring-story"><img src="{{ $userStories->first()->user->avatarUrl() }}" class="w-14 h-14 rounded-full object-cover" alt=""></span>
                    <span class="text-xs muted truncate" style="max-width:64px">{{ $userStories->first()->user->name }}</span>
                </a>
            @endif
        @endforeach

        @if($stories->has(auth()->id()))
            <a href="{{ route('stories.show', auth()->user()) }}" class="flex flex-col items-center gap-1 shrink-0">
                <span class="ring-story"><img src="{{ auth()->user()->avatarUrl() }}" class="w-14 h-14 rounded-full object-cover" alt=""></span>
                <span class="text-xs muted">{{ __('ستوريتك') }}</span>
            </a>
        @endif
    </div>
</div>

@once
<script>
// Pick the photo, then pick who sees it, then publish.
(function () {
    const form = document.getElementById('story-form');
    if (! form) return;
    const input = form.querySelector('[data-story-input]');
    const hidden = document.getElementById('story-audience');
    const hiddenBody = document.getElementById('story-body');
    if (! input || ! hidden) return;

    const LABELS = @json(['everyone' => __('الكل'), 'followers' => __('المتابعين بس'), 'close' => __('المقربين بس')]);

    input.addEventListener('change', function () {
        const file = input.files && input.files[0];
        if (! file) return;
        if (document.getElementById('story-sheet')) return;

        const wrap = document.createElement('div');
        wrap.className = 'wd-backdrop';
        wrap.id = 'story-sheet';
        const sheet = document.createElement('div');
        sheet.className = 'wd-sheet';

        const h = document.createElement('div');
        h.className = 'font-bold';
        h.style.cssText = 'margin:0 4px 10px';
        h.textContent = @json(__('مين يشوف الستوري؟'));

        const img = document.createElement('img');
        img.alt = '';
        img.style.cssText = 'width:100%;max-height:40vh;object-fit:contain;border-radius:16px;background:var(--soft);min-height:80px';

        // A data URL, not a blob URL: the preview has to survive long enough to
        // be seen and the blob got released too early.
        const reader = new FileReader();
        img.__reader = reader; // keep the reader alive until the sheet closes
        reader.onload = function () { img.src = String(reader.result || ''); };
        reader.readAsDataURL(file);

        // The words under the picture. A story with no caption is just a photo,
        // and the box went missing when this sheet was rebuilt.
        const cap = document.createElement('textarea');
        cap.rows = 2;
        cap.maxLength = 500;
        cap.placeholder = @json(__('اكتب حاجة على الستوري... (اختياري)'));
        cap.style.cssText = 'width:100%;box-sizing:border-box;border-radius:14px;padding:12px;margin-top:12px;resize:none;font:inherit;color:inherit;background:var(--soft);border:1px solid rgba(127,127,127,.25)';

        const sel = document.createElement('select');
        sel.style.cssText = 'width:100%;border-radius:14px;padding:12px;margin-top:12px';        ['everyone', 'followers', 'close'].forEach(function (k) {
            const o = document.createElement('option');
            o.value = k;
            o.textContent = LABELS[k];
            if (k === hidden.value) o.selected = true;
            sel.appendChild(o);
        });

        const acts = document.createElement('div');
        acts.style.cssText = 'display:flex;gap:8px;margin-top:10px';
        const go = document.createElement('button');
        go.type = 'button';
        go.className = 'wd-btn primary';
        go.style.flex = '1';
        go.textContent = @json(__('انشر'));
        const no = document.createElement('button');
        no.type = 'button';
        no.className = 'wd-btn';
        no.style.flex = '1';
        no.textContent = @json(__('إلغاء'));
        acts.appendChild(go);
        acts.appendChild(no);

        sheet.appendChild(h);
        sheet.appendChild(img);
        sheet.appendChild(cap);
        sheet.appendChild(sel);
        sheet.appendChild(acts);
        wrap.appendChild(sheet);
        document.body.appendChild(wrap);

        function close() {
            wrap.remove();
        }
        function cancel() {
            close();
            input.value = '';
        }

        wrap.addEventListener('click', function (e) { if (e.target === wrap) cancel(); });
        document.addEventListener('keydown', function esc(e) {
            if (e.key === 'Escape') { document.removeEventListener('keydown', esc); cancel(); }
        });
        no.addEventListener('click', cancel);
        go.addEventListener('click', function () {
            hidden.value = sel.value;
            if (hiddenBody) hiddenBody.value = cap.value.trim();
            go.disabled = true;
            go.textContent = @json(__('بنشر...'));
            form.submit();
        });
    });
})();
</script>
@endonce
