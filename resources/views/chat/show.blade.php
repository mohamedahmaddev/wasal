@extends('layouts.app', ['title' => $partner->name.' - '.__('الرسائل')])

@section('content')
<div class="glass flex flex-col overflow-hidden chat-panel" style="position: relative;">
    <div class="chat-thread-header p-4 flex items-center gap-3" style="border-bottom:1px solid var(--line)">
        <a href="{{ route('chat.index') }}" class="ib md:hidden" style="width:36px;height:36px"><x-icon name="x" :size="16"/></a>
        <a href="{{ route('profile.show', $partner) }}" class="chat-thread-person flex items-center gap-3 min-w-0">
            <img src="{{ $partner->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover shrink-0" alt="">
            <div class="chat-thread-label min-w-0">
                <span class="block font-bold truncate {{ $partner->nameClass(auth()->user()) }}" dir="auto">{{ $partner->name }}</span>
                @php($presence = $partner->presenceLabel(auth()->user()))
                @if($presence)
                    <span class="text-xs" id="presence" style="color:{{ $partner->isOnline() ? '#34d399' : 'var(--muted)' }}">{{ $presence }}</span>
                @endif
                {{-- Typing and recording are presence too: each side's own setting
                     decides whether the hint is sent and whether it is shown. --}}
                <span class="text-xs hidden" id="typing"
                      data-allow-in="{{ $partner->sharesPresenceWith(auth()->user()) ? '1' : '0' }}"
                      data-allow-out="{{ auth()->user()->sharesPresenceWith($partner) ? '1' : '0' }}"
                      style="color:var(--acc)">{{ __('بيكتب...') }}</span>
                <span class="text-xs hidden" id="recording" style="color:var(--acc)">{{ __('بيسجل ريكورد الآن...') }}</span>
            </div>
        </a>
        {{-- Calls and search stay on the bar; the rest of the chat's actions
             live behind one menu, so the partner's name keeps its room on a
             phone. --}}
        <div class="flex items-center gap-1 ms-auto shrink-0">
            <button type="button" class="ib" data-call="audio" data-call-to="{{ $partner->username }}" title="{{ __('مكالمة صوتية') }}" aria-label="{{ __('مكالمة صوتية') }}"><x-icon name="phone" :size="20"/></button>
            <button type="button" class="ib" id="search-btn" title="{{ __('دوّر في المحادثة') }}" aria-label="{{ __('دوّر في المحادثة') }}"><x-icon name="search" :size="20"/></button>
            <details class="chat-more" id="chat-more">
                <summary class="ib" style="width:36px;height:36px" title="{{ __('المزيد') }}" aria-label="{{ __('المزيد') }}"><x-icon name="more" :size="20"/></summary>
                <div class="glass cmenu">
                    <button type="button" data-call="video" data-call-to="{{ $partner->username }}"><x-icon name="video" :size="18"/><span>{{ __('مكالمة فيديو') }}</span></button>
                    <a href="{{ route('chat.media', $partner) }}"><x-icon name="image" :size="18"/><span>{{ __('وسائط المحادثة') }}</span></a>
                    <button type="button" class="{{ \App\Models\ChatPin::has(auth()->user(), $partner) ? 'on' : '' }}" id="pin-btn" data-pinned="{{ \App\Models\ChatPin::has(auth()->user(), $partner) ? '1' : '0' }}" data-url="{{ route('chat.pin', $partner) }}" title="{{ __('تثبيت المحادثة') }}" aria-label="{{ __('تثبيت المحادثة') }}">
                        <x-icon name="pin" :size="18"/><span data-label>{{ \App\Models\ChatPin::has(auth()->user(), $partner) ? __('إلغاء التثبيت') : __('تثبيت المحادثة') }}</span>
                    </button>
                    <button type="button" class="{{ \App\Models\ChatMute::has(auth()->user(), $partner) ? 'on' : '' }}" id="mute-btn" data-muted="{{ \App\Models\ChatMute::has(auth()->user(), $partner) ? '1' : '0' }}" data-url="{{ route('chat.mute', $partner) }}" title="{{ __('كتم المحادثة') }}" aria-label="{{ __('كتم المحادثة') }}">
                        <x-icon name="bell" :size="18"/><span data-label>{{ \App\Models\ChatMute::has(auth()->user(), $partner) ? __('إلغاء الكتم') : __('كتم المحادثة') }}</span>
                    </button>
                    <button type="button" id="archive-btn" data-url="{{ route('chat.archive', $partner) }}" title="{{ __('أرشفة المحادثة') }}" aria-label="{{ __('أرشفة المحادثة') }}"><x-icon name="archive" :size="18"/><span>{{ __('أرشفة المحادثة') }}</span></button>
                </div>
            </details>
        </div>
    </div>

    <div id="search-panel" class="hidden p-3" style="border-bottom:1px solid var(--line)">
        <div class="flex items-center gap-2">
            <input id="search-input" autocomplete="off" class="flex-1 min-w-0" style="border-radius:999px" placeholder="{{ __('دوّر في المحادثة...') }}" aria-label="{{ __('دوّر في المحادثة') }}">
            <button id="search-close" type="button" class="ib" style="width:36px;height:36px" title="{{ __('إغلاق') }}"><x-icon name="x" :size="16"/></button>
        </div>
        <div id="search-results" class="mt-2 space-y-1" style="max-height:38vh;overflow-y:auto"></div>
    </div>

    <div id="sel-bar">
        <button id="sel-cancel" type="button" class="ib" title="{{ __('إلغاء') }}"><x-icon name="x" :size="18"/></button>
        <span id="sel-count" class="font-bold flex-1"></span>
        <button id="sel-delete" type="button" class="ib" style="color:#fb7185" title="{{ __('مسح') }}"><x-icon name="trash" :size="20"/></button>
    </div>

    <div id="messages" class="flex-1 min-h-0 overflow-y-auto p-4 space-y-3">
        @if($messages->isEmpty())
            {{-- An empty thread is an invitation, not a dead end. --}}
            <div class="h-full flex flex-col items-center justify-center text-center gap-3" id="first-message">
                <img src="{{ $partner->avatarUrl() }}" class="w-16 h-16 rounded-full object-cover" alt="">
                <div>
                    <div class="font-bold">{{ __('لسه مفيش رسايل بينكم') }}</div>
                    <div class="text-sm muted">{{ __('ابدأ بسؤال بسيط، أو دوس على واحدة من دي:') }}</div>
                </div>
                <div class="flex flex-wrap gap-2 justify-center">
                    @foreach([__('إزيك؟ 👋'), __('شفت البوست بتاعك وعجبني'), __('عامل إيه النهاردة؟')] as $opener)
                        <button type="button" class="ab opener" data-text="{{ $opener }}">{{ $opener }}</button>
                    @endforeach
                </div>
            </div>
        @else
            @include('partials.messages', ['messages' => $messages, 'me' => auth()->user()])
        @endif
    </div>
    {{-- The opener chips and the invitation live in public/js/chat.js now. --}}

    <button id="jump" type="button" class="ib grad hidden" style="position:absolute; inset-inline-end:16px; bottom:88px; width:36px; height:36px; color:var(--onacc); z-index:5" title="{{ __('أحدث الرسائل') }}"><x-icon name="down" :size="18"/></button>

    <div id="voice-preview" class="hidden p-3 flex items-center gap-2" style="border-top:1px solid var(--line)">
        <audio id="voice-audio" controls style="height:36px;max-width:220px"></audio>
        <button id="voice-cancel" type="button" class="ib" title="{{ __('امسح') }}"><x-icon name="x" :size="18"/></button>
        <button id="voice-send" type="button" class="ib grad" style="color:var(--onacc)" title="{{ __('ابعت') }}"><x-icon name="send" :size="18"/></button>
    </div>

    <div id="reply-bar">
        <div class="reply-quote"><b id="reply-name"></b><span id="reply-text"></span></div>
        <button id="reply-cancel" type="button" class="ib" style="width:36px;height:36px" title="{{ __('إلغاء') }}"><x-icon name="x" :size="16"/></button>
    </div>

    <div id="img-tray" class="hidden p-3 flex gap-3 overflow-x-auto" style="border-top:1px solid var(--line)"></div>

    <form id="send-form" method="POST" action="{{ route('chat.store', $partner) }}" enctype="multipart/form-data" class="p-3 flex gap-2 items-center" style="border-top:1px solid var(--line)">
        @csrf
        <button id="mic-btn" type="button" class="ib" style="display:none" title="{{ __('تسجيل صوتي') }}"><x-icon name="mic" :size="20"/></button>
        <label class="ib cursor-pointer" title="{{ __('صورة') }}"><x-icon name="image" :size="20"/>
            <input id="send-image" type="file" accept="image/*" multiple class="hidden">
        </label>
        <input name="body" autocomplete="off" placeholder="{{ __('اكتب رسالة...') }}" class="flex-1 min-w-0" style="border-radius:999px">
        <button id="send-btn" type="submit" class="ib grad" style="color:var(--onacc)" title="{{ __('ابعت') }}" aria-label="{{ __('ابعت') }}">
            <span id="ico-send"><x-icon name="send" :size="20"/></span>
            <span id="ico-like" class="hidden"><x-icon name="thumb" :size="20"/></span>
        </button>
    </form>
</div>

    {{-- Everything the chat script needs to know, written once. --}}
    <script type="application/json" id="chat-boot">{!! json_encode([
                'k1' => route('chat.messages', $partner),
        'k2' => $partner->username,
        'k3' => auth()->id(),
        'k4' => __('إعجاب'),
        'k5' => __('ابعت'),
        'k6' => __('اكتب تعليق...'),
        'k7' => __('شيل'),
        'k8' => __('جرّب تاني'),
        'k9' => __('ما اتبعتتش'),
        'k10' => $partner->name,
        'k11' => url('chat/@'.$partner->username.'/messages'),
        'k12' => route('chat.delete', $partner),
        'k13' => route('chat.forward-targets'),
        'k14' => url('chat/@'.$partner->username.'/messages'),
        'k15' => __('انت'),
        'k16' => __('رد'),
        'k17' => __('مسح'),
        'k18' => __('إلغاء'),
        'k19' => __('تمسح الرسالة؟'),
        'k20' => __('تمسح الرسايل دي؟'),
        'k21' => __('مسح عندي بس'),
        'k22' => __('مسح عند الكل'),
        'k23' => __('الطرف التاني هيفضل شايفها.'),
        'k24' => __('هتختفي عند الاتنين وهتبان "رسالة اتمسحت".'),
        'k25' => __('تعديل'),
        'k26' => __('حفظ'),
        'k27' => __('التعديل ما تمش، جرّب تاني.'),
        'k28' => __('محدد'),
        'k29' => __('رسالة اتمسحت'),
        'k30' => __('معرفتش أبعت الرياكشن.'),
        'k31' => __('المسح ما تمش، جرّب تاني.'),
        'k32' => __('تحويل'),
        'k33' => __('اتبعتت لـ :name'),
        'k34' => __('مفيش محادثات تانية تحوّلها.'),
        'k35' => __('بيتحمّل…'),
        'k36' => __('التحويل ما تمش، جرّب تاني.'),
        'k37' => __('المتصفح رافض إذن المايك. افتح إعدادات الموقع في المتصفح واسمح بالميكروفون وجرّب تاني.'),
        'k38' => __('مفيش مايك متاح على الجهاز ده.'),
        'k39' => __('مش قادر أوصل للمايك.'),
        'k40' => auth()->id(),
        'k41' => $partner->id,
        'k42' => __('كتم المحادثة'),
        'k43' => __('إلغاء الكتم'),
        'k44' => __('تثبيت المحادثة'),
        'k45' => __('إلغاء التثبيت'),
        'k46' => route('chat.search', $partner),
        'k47' => __('مفيش رسايل فيها الكلمة دي.'),
        'k48' => __('اكتب حرفين على الأقل.'),
        'k49' => __('الرسالة دي أقدم من اللي محمّل على الشاشة دلوقتي.'),
        'k50' => __('البحث اتعطل، جرب تاني.'),
        'k51' => __('أنت'),
        'k52' => route('chat.index'),
        'typingUrl' => route('chat.typing', $partner),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection

@push('scripts')
<script src="{{ asset('js/chat.js') }}?v={{ @filemtime(public_path('js/chat.js')) }}"></script>
@endpush
