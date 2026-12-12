<article class="glass p-5 fade-up" data-post-id="{{ $post->original()->id }}">
    @if($post->repostOf)
        <a href="{{ route('profile.show', $post->user) }}" class="mb-3 flex items-center gap-2" style="color:var(--acc)" data-repost-header>
            <img src="{{ $post->user->avatarUrl() }}" class="w-7 h-7 rounded-full object-cover" alt="">
            <span class="min-w-0 text-xs font-semibold flex items-center gap-1 flex-wrap">
                <x-icon name="repeat" :size="15"/>
                <b class="{{ $post->user->nameClass(auth()->user()) }}" style="word-break:break-word">{{ $post->user->name }}</b>
                <span>{{ __('أعاد النشر') }}</span>
                <span class="muted" style="font-weight:400">· {{ $post->created_at->diffForHumans() }}</span>
            </span>
        </a>
    @endif

    @if($post->pinned_at && request()->routeIs('profile.show'))
        <div class="mb-2 text-xs font-semibold flex items-center gap-1" style="color:var(--acc)" data-pinned-badge><x-icon name="pin" :size="14"/>{{ __('مثبّت') }}</div>
    @endif

    <div class="flex items-center justify-between mb-3">
        <a href="{{ route('profile.show', $post->original()->user) }}" class="flex items-center gap-3 min-w-0">
            <img src="{{ $post->original()->user->avatarUrl() }}" class="w-11 h-11 rounded-full object-cover" alt="">
            <div class="min-w-0">
                <div class="font-bold truncate {{ $post->original()->user->nameClass(auth()->user()) }}">{{ $post->original()->user->name }}</div>
                <div class="text-xs muted" dir="ltr">{{ '@'.$post->original()->user->username }} · {{ $post->original()->created_at->diffForHumans() }}@if($post->original()->edited_at) · {{ __('معدّل') }}@endif</div>
            </div>
        </a>
        @if(!empty($post->suggested) && auth()->id() !== $post->user_id)
            <span class="tag">{{ __('مقترح لك') }}</span>
        @endif
        <div class="flex items-center gap-1">
            @if(auth()->id() === $post->user_id && ! $post->repost_of_id)
                <a href="{{ route('posts.edit', $post) }}" class="ib" style="width:38px;height:38px" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل البوست') }}"><x-icon name="edit" :size="18"/></a>
            @endif
            {{-- The author, or the admin of the group or owner of the page it was written in. --}}
            @if(! $post->repost_of_id && (auth()->id() === $post->user_id || $post->moderatedBy(auth()->user())))
                <form method="POST" action="{{ route('posts.destroy', $post) }}" data-confirm="{{ __('تمسح البوست؟') }}" data-confirm-text="{{ __('هيتمسح معاه التعليقات واللايكات.') }}">
                    @csrf @method('DELETE')
                    <button class="ib" style="color:#fb7185;width:38px;height:38px" title="{{ __('مسح') }}"><x-icon name="trash" :size="18"/></button>
                </form>
            @endif
            @auth
            <button type="button" class="ib" style="width:38px;height:38px" title="{{ __('خيارات') }}"
                    data-post-menu
                    data-post-url="{{ route('posts.show', $post->original()) }}"
                    data-save-url="{{ route('posts.save', $post->original()) }}"
                    data-saved="{{ auth()->user()->hasSavedPost($post->original()->id) ? '1' : '0' }}"
                    @if($post->user_id === auth()->id() && ! $post->repost_of_id && ! $post->group_id && ! $post->page_id) data-pin-url="{{ route('posts.pin', $post) }}" data-pinned="{{ $post->pinned_at ? '1' : '0' }}" @endif
                    @if($post->original()->user_id !== auth()->id()) data-report-url="{{ route('posts.report', $post->original()) }}" @endif
                    data-author="{{ $post->original()->user->name }}"><x-icon name="more" :size="18"/></button>
            @endauth
        </div>
    </div>

    @if($post->original()->body)
        <a href="{{ route('posts.show', $post->original()) }}" class="block"><p class="mb-3 leading-8" style="word-break:break-word">{!! $post->original()->linkedBody() !!}</p></a>
    @endif
    @if($post->original()->image)
        @php
            $imageAlt = trim(preg_replace('/\s+/u', ' ', \Illuminate\Support\Str::limit(strip_tags((string) $post->original()->body), 120)));
        @endphp
        <img src="{{ $post->original()->imageThumbUrl() }}" data-full="{{ $post->original()->imageUrl() }}" class="postimg mb-3" alt="{{ $imageAlt !== '' ? $imageAlt : __('صورة من :name', ['name' => $post->original()->user->name]) }}" loading="lazy">
    @endif

    @include('partials.poll', ['post' => $post])

    <div class="flex items-center gap-2 flex-wrap">
        @auth
        <form method="POST" action="{{ route('posts.like', $post->original()) }}" data-like>
            @csrf
            <button class="ab like {{ $post->original()->isLikedBy(auth()->user()) ? 'on' : '' }}" aria-label="{{ __('إعجاب') }}"><x-icon name="heart" :size="18"/><span class="count">{{ $post->original()->likes->count() }}</span></button>
        </form>
        @else
        <a href="{{ route('login') }}" class="ab" title="{{ __('سجّل دخولك عشان تعمل لايك') }}" aria-label="{{ __('إعجاب') }}"><x-icon name="heart" :size="18"/><span class="count">{{ $post->original()->likes->count() }}</span></a>
        @endauth
        <a href="{{ route('posts.show', $post->original()) }}" class="ab" aria-label="{{ __('تعليق') }}"><x-icon name="comment" :size="18"/><span class="ccount">{{ $post->original()->comments->count() }}</span></a>
        @if(($showAll ?? false) && $post->original()->views > 0)
            <span class="ab" style="opacity:.7;cursor:default" title="{{ __('مشاهدة') }}" aria-label="{{ __('مشاهدة') }}"><x-icon name="eye" :size="18"/><span class="count">{{ $post->original()->views }}</span></span>
        @endif
        <button type="button" class="ab" title="{{ __('شارك البوست') }}" aria-label="{{ __('شارك البوست') }}"
                data-share-url="{{ route('posts.show', $post->original()) }}"
                data-share-title="{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', strip_tags((string) $post->original()->body)), 80) ?: __('بوست على وصال') }}"
                onclick="wasalSharePost(this.dataset.shareUrl, this.dataset.shareTitle)"><x-icon name="send" :size="18"/></button>
        @auth
        @if(auth()->id() !== $post->original()->user_id)
            @php $mine = $post->original()->reposts->contains('user_id', auth()->id()); @endphp
            <form method="POST" action="{{ route('posts.repost', $post->original()) }}" data-repost data-repost-caption="{{ $mine ? '0' : '1' }}" title="{{ $mine ? __('إلغاء الريبوست') : __('ريبوست') }}">
                @csrf
                <input type="hidden" name="body" value="">
                <button class="ab {{ $mine ? 'on' : '' }}"><x-icon name="repeat" :size="18"/><span class="count">{{ $post->original()->reposts->count() }}</span></button>
            </form>
        @else
            <span class="ab" style="opacity:.6;cursor:default"><x-icon name="repeat" :size="18"/><span class="count">{{ $post->original()->reposts->count() }}</span></span>
        @endif
        @else
            <span class="ab" style="opacity:.6;cursor:default" title="{{ __('ريبوست') }}"><x-icon name="repeat" :size="18"/><span class="count">{{ $post->original()->reposts->count() }}</span></span>
        @endauth
        @if(auth()->check() && auth()->id() !== $post->original()->user_id)
            {{-- "مش مهتم": same toggle the app has, it just takes the post out of my own feed. --}}
            <form method="POST" action="{{ route('posts.hide', $post->original()) }}">
                @csrf
                <button class="ab" style="opacity:.7" title="{{ __('مش مهتم') }}" aria-label="{{ __('مش مهتم') }}"><x-icon name="eye-off" :size="18"/></button>
            </form>
        @elseif(auth()->check() && ! $post->original()->repost_of_id && ! $post->original()->group_id && ! $post->original()->page_id)
            {{-- الأرشفة: البوست يتشال من البروفايل من غير ما يتمسح. --}}
            <form method="POST" action="{{ route('posts.archive', $post->original()->id) }}">
                @csrf
                <button class="ab" style="opacity:.7" title="{{ __('أرشفة البوست') }}" aria-label="{{ __('أرشفة البوست') }}"><x-icon name="archive" :size="18"/></button>
            </form>
        @endif
    </div>

    @if(($showAll ?? false) && $post->original()->comments->isNotEmpty())
        @php $activeSort = $commentSort ?? 'oldest'; @endphp
        <div class="mt-3 flex items-center gap-2" data-comment-sort style="font-size:.82rem">
            <span class="muted">{{ __('ترتيب التعليقات') }}</span>
            @foreach(['oldest' => __('الأقدم'), 'newest' => __('الأحدث'), 'relevant' => __('الأكثر تفاعلًا')] as $key => $label)
                <a href="{{ route('posts.show', $post->original()) }}?sort={{ $key }}"
                   class="px-2 py-1"
                   style="border-radius:999px;border:1px solid {{ $activeSort === $key ? 'var(--acc)' : 'var(--line)' }};color:{{ $activeSort === $key ? 'var(--acc)' : 'var(--muted)' }};background:var(--soft)">{{ $label }}</a>
            @endforeach
        </div>
    @endif

    <div class="mt-4 space-y-2">
        @php
            $allComments = $post->original()->comments;
            $replies = $allComments->whereNotNull('parent_id')->sortBy('created_at')->groupBy('parent_id');
            // A pinned comment sits at the top; the rest keep whatever order the page asked for.
            $topComments = $allComments->whereNull('parent_id')
                ->sortBy(fn ($c) => $c->pinned_at ? 0 : 1);
        @endphp
        @foreach((($showAll ?? false) ? $topComments : $topComments->take(3)) as $comment)
            @include('partials.comment', ['comment' => $comment, 'post' => $post->original(), 'replies' => $replies])
        @endforeach
        @auth
        <form method="POST" action="{{ route('posts.comments.store', $post->original()) }}" data-comment class="flex gap-2 items-center">
            @csrf
            <input name="body" placeholder="{{ __('اكتب تعليق...') }}" title="{{ __('اكتب @اسم_المستخدم عشان تذكر حد') }}" class="flex-1 text-sm" style="border-radius:999px">
            <button type="button" data-mic class="ib" style="display:none" title="{{ __('تسجيل صوتي') }}"><x-icon name="mic" :size="16"/></button>
            <button class="ib grad" style="color:var(--onacc)" title="{{ __('تعليق') }}"><x-icon name="send" :size="18"/></button>
        </form>
        @else
        <a href="{{ route('login') }}" class="btn w-full justify-center">{{ __('ادخل عشان تعلّق') }}</a>
        @endauth
    </div>
</article>
