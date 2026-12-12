@extends('layouts.app', ['title' => __('الإعدادات - وصال')])

@section('content')
<div class="space-y-5">
    <div class="glass p-5">
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="settings" :size="22"/>{{ __('الإعدادات') }}</h1>
        <p class="muted text-sm mt-1">{{ __('التحكم في حسابك ومن تشوفه ومن ما بتشوفهوش.') }}</p>
    </div>

    @if(auth()->user()->is_admin)
    <a href="{{ route('admin.dashboard') }}" data-admin-link class="glass glass-hover p-5 flex items-center gap-3 font-bold"><x-icon name="shield" :size="22"/>{{ __('لوحة الأدمن') }}</a>
    @endif

    <div class="glass p-5">
        <h2 class="font-bold flex items-center gap-2 mb-3"><x-icon name="globe" :size="20"/>{{ __('اللغة والحساب') }}</h2>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('lang.switch', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" class="btn btn-soft">
                <x-icon name="globe" :size="18"/>{{ app()->getLocale() === 'ar' ? 'English' : 'عربي' }}
            </a>
            <a href="{{ route('posts.saved') }}" class="btn btn-soft"><x-icon name="archive" :size="18"/>{{ __('المحفوظات') }}</a>
            <a href="{{ route('archive') }}" class="btn btn-soft"><x-icon name="archive" :size="18"/>{{ __('الأرشيف') }}</a>
            <a href="{{ route('settings.export') }}" class="btn btn-soft"><x-icon name="archive" :size="18"/>{{ __('حمّل بياناتي') }}</a>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="btn btn-soft" style="color:#fb7185"><x-icon name="logout" :size="18"/>{{ __('خروج') }}</button>
            </form>
        </div>
    </div>

    <div class="glass p-5" id="notification-prefs">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="bell" :size="20"/>{{ __('الإشعارات') }}</h2>
        <p class="text-sm muted mb-3">{{ __('اختار إيه اللي يوصلك في الجرس.') }}</p>
        @php($mutedNotifications = \App\Services\NotificationPrefs::muted(auth()->user()))
        <form method="POST" action="{{ route('settings.notifications') }}" class="space-y-1">
            @csrf
            @foreach(['likes' => __('الإعجابات'), 'comments' => __('التعليقات والردود'), 'follows' => __('المتابعات الجديدة'), 'events' => __('المناسبات'), 'topics' => __('التوبيكات اللي بتتابعها')] as $group => $label)
                <label class="flex items-center gap-3 py-1" style="cursor:pointer">
                    <input type="checkbox" name="notify_{{ $group }}" value="1" @checked(! in_array($group, $mutedNotifications, true))>
                    <span class="text-sm">{{ $label }}</span>
                </label>
            @endforeach
            <button class="ab" style="margin-top:.4rem">{{ __('احفظ') }}</button>
        </form>
    </div>

    @if(auth()->user()->first_steps_hidden_at)
        <div class="glass p-5" id="first-steps-setting">
            <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="sparkles" :size="20"/>{{ __('خطواتك الأولى') }}</h2>
            <p class="text-sm muted mb-3">{{ __('خبيتها من الرئيسية. لو عايز ترجّعها، دوس هنا.') }}</p>
            <form method="POST" action="{{ route('first-steps.restore') }}">@csrf
                <button class="ab">{{ __('رجّع خطواتك الأولى') }}</button>
            </form>
        </div>
    @endif

    <div class="glass p-5" id="change-password">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="lock" :size="20"/>{{ __('تغيير الباسورد') }}</h2>
        <p class="muted text-xs mb-4">{{ __('لو الإدارة عملتلك باسورد مؤقت، غيّره من هنا لباسورد بتاعك.') }}</p>
        @if(session('status'))
            <p class="text-sm mb-3" style="color:#34d399">{{ session('status') }}</p>
        @endif
        <form method="POST" action="{{ route('settings.password') }}" class="space-y-3">@csrf
            <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="current_password" required dir="ltr" autocomplete="current-password" placeholder="{{ __('الباسورد الحالي') }}" class="field"></div>
            @error('current_password')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
            <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password" required dir="ltr" autocomplete="new-password" placeholder="{{ __('الباسورد الجديد (8 حروف على الأقل)') }}" class="field"></div>
            <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password_confirmation" required dir="ltr" autocomplete="new-password" placeholder="{{ __('الباسورد الجديد مرة تانية') }}" class="field"></div>
            @error('password')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
            <button class="btn"><x-icon name="check" :size="18"/>{{ __('حفظ الباسورد') }}</button>
        </form>

        <form method="POST" action="{{ route('settings.logoutAll') }}" class="mt-3" onsubmit="return confirm('{{ __('متأكد؟ هتخرج من كل الأجهزة والتطبيق.') }}')">@csrf
            <button class="ab w-full justify-center" style="color:#fb7185"><x-icon name="logout" :size="16"/>{{ __('اخرج من كل الأجهزة') }}</button>
        </form>
    </div>

    {{-- The second step at sign-in: a code from an app, not just a password. --}}
    <div class="glass p-5" id="two-factor">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="shield" :size="20"/>{{ __('التحقق بخطوتين') }}</h2>
        <p class="muted text-xs mb-3">
            @if(auth()->user()->hasTwoFactor())
                {{ __('شغال: بعد الباسورد بيطلب كود من تطبيق المصادقة.') }}
            @else
                {{ __('كود من تطبيق المصادقة بعد الباسورد، عشان الباسورد لوحده ميبقاش كفاية.') }}
            @endif
        </p>
        <a href="{{ route('settings.two-factor.show') }}" class="btn btn-soft">
            <x-icon name="shield" :size="18"/>
            {{ auth()->user()->hasTwoFactor() ? __('إدارة التحقق بخطوتين') : __('فعّله') }}
        </a>
    </div>

    {{-- Closing the account: the only door out, and it does not open twice. --}}
    <div class="glass p-5" id="close-account" style="border:1px solid rgba(251,113,133,.35)">
        <h2 class="font-bold flex items-center gap-2 mb-1" style="color:#fb7185"><x-icon name="trash" :size="20"/>{{ __('حذف الحساب') }}</h2>
        <p class="muted text-xs mb-4">{{ __('حسابك هيتقفل، ومنشوراتك وتعليقاتك وستوريك وصورك هتتمسح خلاص. الرسايل اللي بعتها هتفضل عند اللي بعتّهالهم باسم «حساب محذوف». مفيش رجوع بعد كده.') }}</p>
        <form method="POST" action="{{ route('settings.deleteAccount') }}" class="space-y-3"
              onsubmit="return confirm(@json(__('متأكد؟ الحساب هيتقفل ومش هترجع تاني.')))">
            @csrf
            <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password" required dir="ltr" autocomplete="current-password" placeholder="{{ __('الباسورد') }}" class="field"></div>
            @error('password')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
            <div class="field-wrap"><x-icon name="trash" :size="20"/><input type="text" name="confirm" required placeholder="{{ __('اكتب كلمة «حذف» للتأكيد') }}" class="field"></div>
            @error('confirm')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
            <button class="ab w-full justify-center" style="color:#fb7185"><x-icon name="trash" :size="16"/>{{ __('احذف حسابي') }}</button>
        </form>
    </div>

    {{-- Only visible inside the Android app: device permissions and the system settings page. --}}
    <div class="glass p-5" id="app-permissions" style="display:none">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="shield" :size="20"/>{{ __('أذونات التطبيق') }}</h2>
        <p class="muted text-xs mb-3">{{ __('الموقع والكاميرا والمايك والإشعارات. لو رفضت إذن قبل كده، افتح إعدادات التطبيق وفعّله من هناك.') }}</p>
        <div class="space-y-2 text-sm mb-3" data-perm-list></div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" class="btn btn-soft" data-perm-request><x-icon name="check" :size="18"/>{{ __('اطلب الأذونات') }}</button>
            <button type="button" class="btn btn-soft" data-perm-settings><x-icon name="settings" :size="18"/>{{ __('إعدادات التطبيق') }}</button>
        </div>
    </div>

    <div class="glass p-5" id="muted-words">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="ban" :size="20" style="color:#fbbf24"/>{{ __('الكلمات المخفية') }}</h2>
        <p class="muted text-xs mb-4">{{ __('أي كلمة تكتبها هنا، أي بوست فيها مش هيظهر لك في الفيد ولا في استكشف. الكلمة بتتقارن من غير ما تفرق حروف كبيرة أو صغيرة.') }}</p>

        <form method="POST" action="{{ route('settings.mutedWords.store') }}" class="flex items-center gap-2">
            @csrf
            <div class="field-wrap flex-1"><x-icon name="ban" :size="20"/><input type="text" name="word" maxlength="40" required placeholder="{{ __('كلمة أو اسم') }}" class="field"></div>
            <button class="btn btn-soft" style="padding:.55rem 1rem"><x-icon name="plus" :size="16"/>{{ __('ضيف') }}</button>
        </form>
        @error('word')<p class="text-xs mt-2" style="color:#fb7185">{{ $message }}</p>@enderror

        <div class="flex items-center gap-2 flex-wrap mt-4">
            @foreach($mutedWords as $word)
                <form method="POST" action="{{ route('settings.mutedWords.destroy', $word) }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-soft" style="padding:.4rem .7rem" title="{{ __('شيلها من القائمة') }}">
                        <x-icon name="x" :size="14"/>{{ $word->word }}
                    </button>
                </form>
            @endforeach
        </div>

        <p class="muted text-sm mt-3 {{ $mutedWords->count() ? 'hidden' : '' }}">{{ __('مفيش كلمات مخفية دلوقتي.') }}</p>
    </div>

    <div class="glass p-5" id="blocked">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="ban" :size="20" style="color:#fb7185"/>{{ __('الحسابات المحظورة') }}</h2>
        <p class="muted text-xs mb-4">{{ __('المحظورين مش بيشوفوا بوستاتك ومش بيوصلوك رسايل، ومش بيظهروا لك في الفيد ولا في البحث.') }}</p>

        <div class="space-y-2">
            @foreach($blocked as $b)
                <div class="flex items-center gap-3" data-block-row="{{ $b->id }}" style="padding:8px 0;border-bottom:1px solid var(--soft)">
                    <a href="{{ route('profile.show', $b) }}" class="flex items-center gap-3 min-w-0 flex-1">
                        <img src="{{ $b->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold truncate">{{ $b->name }}</div>
                            <div class="text-xs muted truncate" dir="ltr">{{ '@'.$b->username }}</div>
                        </div>
                    </a>
                    <form method="POST" action="{{ route('users.block', $b) }}" data-block>@csrf
                        <button class="btn btn-soft" style="padding:.5rem 1rem" title="{{ __('إلغاء الحظر') }}">
                            <x-icon name="check" :size="16"/>{{ __('إلغاء الحظر') }}
                        </button>
                    </form>
                </div>
            @endforeach
        </div>

        <p class="muted text-sm {{ $blocked->count() ? 'hidden' : '' }}" id="blocked-empty">{{ __('مفيش حد محظور دلوقتي.') }}</p>
    </div>

    <div class="glass p-5" id="muted-people">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="bell" :size="20"/>{{ __('الحسابات المكتومة') }}</h2>
        <p class="muted text-xs mb-4">{{ __('المكتوم مش بيعرف إنك كتمته، وبروفايله بتفضل تفتحها. بس بوستاته مش بتظهر لك في الفيد ولا في البحث ولا في الهاشتاجات.') }}</p>

        <div class="space-y-2">
            @foreach($mutedPeople as $m)
                <div class="flex items-center gap-3" data-mute-row="{{ $m->id }}" style="padding:8px 0;border-bottom:1px solid var(--soft)">
                    <a href="{{ route('profile.show', $m) }}" class="flex items-center gap-3 min-w-0 flex-1">
                        <img src="{{ $m->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold truncate">{{ $m->name }}</div>
                            <div class="text-xs muted truncate" dir="ltr">{{ '@'.$m->username }}</div>
                        </div>
                    </a>
                    <form method="POST" action="{{ route('settings.mute', $m) }}" data-mute>@csrf
                        <button class="btn btn-soft" style="padding:.5rem 1rem" title="{{ __('إلغاء الكتم') }}">
                            <x-icon name="check" :size="16"/>{{ __('إلغاء الكتم') }}
                        </button>
                    </form>
                </div>
            @endforeach
        </div>

        <p class="muted text-sm {{ $mutedPeople->count() ? 'hidden' : '' }}" id="muted-empty">{{ __('مفيش حد مكتوم دلوقتي.') }}</p>
    </div>

    @php($isPrivate = (bool) auth()->user()->is_private)
    <div class="glass p-5" id="private-account">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="lock" :size="20"/>{{ __('حساب خاص') }}</h2>
        <p class="muted text-xs mb-4">{{ __('لما حسابك يبقى خاص، أي حد عايز يتابعك بيبعت طلب وانت اللي تقبله. بوستاتك بتوصل للمتابعين اللي وافقت عليهم بس.') }}</p>
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <div class="text-sm">
                {{ $isPrivate ? __('دلوقتي حسابك خاص.') : __('دلوقتي حسابك عام.') }}
                @if($pendingCount)
                    <a href="{{ route('followRequests.index') }}" class="ab mr-2">{{ __('طلبات المتابعة') }} ({{ $pendingCount }})</a>
                @else
                    <a href="{{ route('followRequests.index') }}" class="muted text-xs">{{ __('طلبات المتابعة') }}</a>
                @endif
            </div>
            <form method="POST" action="{{ route('settings.private') }}">
                @csrf
                <input type="hidden" name="private" value="{{ $isPrivate ? '0' : '1' }}">
                <button type="submit" class="btn {{ $isPrivate ? 'btn-soft' : '' }}" style="padding:.45rem .8rem">
                    <x-icon name="lock" :size="16"/>{{ $isPrivate ? __('خليه عام') : __('خليه خاص') }}
                </button>
            </form>
        </div>
    </div>

    @php($defaultLabel = auth()->user()->story_privacy === 'followers' ? __('المتابعين بس') : __('الكل'))
    <div class="glass p-5" id="story-privacy">
        <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="shield" :size="20"/>{{ __('مين يشوف ستورياتك') }}</h2>
        <p class="muted text-xs mb-4">{{ __('الافتراضي في حسابك') }}: <b>{{ $defaultLabel }}</b> — {{ __('تغيّره من تعديل البروفايل. وهنا تظبط كل واحد لوحده.') }}</p>

        <div class="space-y-2">
            @foreach($followers as $f)
                <div class="flex items-center gap-3" data-friend-row="{{ $f->id }}" style="padding:8px 0;border-bottom:1px solid var(--soft)">
                    <a href="{{ route('profile.show', $f) }}" class="flex items-center gap-3 min-w-0 flex-1">
                        <img src="{{ $f->avatarUrl() }}" class="w-10 h-10 rounded-full object-cover" alt="">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold truncate">{{ $f->name }}</div>
                            <div class="text-xs muted truncate" dir="ltr">{{ '@'.$f->username }}</div>
                        </div>
                    </a>
                    <div class="flex items-center gap-2 shrink-0">
                        <form method="POST" action="{{ route('settings.close', $f) }}" data-list-toggle>
                            @csrf
                            <button type="submit" class="btn btn-soft {{ in_array($f->id, $closeIds) ? 'on' : '' }}"
                                    style="padding:.45rem .7rem" title="{{ __('المقربين') }}"
                                    data-on-title="{{ __('شيله من المقربين') }}">
                                <x-icon name="sparkles" :size="16"/>{{ __('مقرب') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('settings.hidden', $f) }}" data-list-toggle>
                            @csrf
                            <button type="submit" class="btn btn-soft {{ in_array($f->id, $hiddenIds) ? 'on' : '' }}"
                                    style="padding:.45rem .7rem" title="{{ __('مخفي من ستورياتك') }}"
                                    data-on-title="{{ __('رجّعه يشوف ستورياتك') }}">
                                <x-icon name="lock" :size="16"/>{{ __('مخفي') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        <p class="muted text-sm {{ $followers->count() ? 'hidden' : '' }}" id="friends-empty">{{ __('مفيش متابعين لسه. لما حد يتابعك هيظهر هنا.') }}</p>
        <p class="muted text-xs mt-3">{{ __('«مقرب» = يشوف ستورياتك اللي للكل والمتابعين والمقربين. «مخفي» = مش يشوف أي ستوري ليك، ومفيش حاجة تتفوق عليها.') }}</p>
    </div>
</div>
@endsection

