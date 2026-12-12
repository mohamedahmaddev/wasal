@extends('layouts.app', ['title' => __('التحقق بخطوتين - وصال')])

@section('content')
<div class="max-w-xl mx-auto px-4 py-8 space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('settings.index') }}" class="ab" aria-label="{{ __('رجوع') }}"><x-icon name="chev-l" :size="18"/></a>
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon name="shield" :size="22"/>{{ __('التحقق بخطوتين') }}</h1>
    </div>

    @if(session('status'))
        <p class="glass p-3 text-sm" style="color:#34d399">{{ session('status') }}</p>
    @endif

    @if($recoveryCodes)
        {{-- Shown once: the server keeps only hashes, so these cannot be shown again. --}}
        <div class="glass p-5" style="border:1px solid rgba(52,211,153,.4)">
            <h2 class="font-bold mb-1">{{ __('أكواد الاسترجاع') }}</h2>
            <p class="muted text-xs mb-3">{{ __('كل كود بيشتغل مرة واحدة، لو التطبيق مش في إيدك. احفظهم في مكان آمن دلوقتي، مش هيتعرضوا تاني.') }}</p>
            <div class="grid grid-cols-2 gap-2" dir="ltr">
                @foreach($recoveryCodes as $code)
                    <code class="glass px-3 py-2 text-sm text-center">{{ $code }}</code>
                @endforeach
            </div>
        </div>
    @endif

    @if($confirmed)
        <div class="glass p-5">
            <h2 class="font-bold flex items-center gap-2 mb-1"><x-icon name="check" :size="18"/>{{ __('شغال') }}</h2>
            <p class="muted text-xs mb-4">{{ __('من دلوقتي، أي دخول جديد بيطلب كود من تطبيق المصادقة بعد الباسورد.') }}</p>

            <form method="POST" action="{{ route('settings.two-factor.regenerate') }}" class="space-y-3">
                @csrf
                <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password" required dir="ltr" autocomplete="current-password" class="field" placeholder="{{ __('الباسورد') }}"></div>
                @error('password')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
                <button class="btn btn-soft"><x-icon name="repeat" :size="18"/>{{ __('أكواد استرجاع جديدة') }}</button>
            </form>
        </div>

        <div class="glass p-5" style="border:1px solid rgba(251,113,133,.35)">
            <h2 class="font-bold flex items-center gap-2 mb-1" style="color:#fb7185"><x-icon name="ban" :size="18"/>{{ __('اقفله') }}</h2>
            <p class="muted text-xs mb-4">{{ __('هتحتاج الباسورد. القفل بيمسح الأجهزة التانية والجلسات اللي مفتوحة في المتصفحات، وتوكنات التطبيق.') }}</p>
            <form method="POST" action="{{ route('settings.two-factor.disable') }}" class="space-y-3"
                  onsubmit="return confirm(@json(__('متأكد؟ التحقق بخطوتين هيتقفل.')))">
                @csrf
                <div class="field-wrap"><x-icon name="lock" :size="20"/><input type="password" name="password" required dir="ltr" autocomplete="current-password" class="field" placeholder="{{ __('الباسورد') }}"></div>
                <button class="ab w-full justify-center" style="color:#fb7185"><x-icon name="ban" :size="16"/>{{ __('اقفل التحقق بخطوتين') }}</button>
            </form>
        </div>
    @elseif($secret)
        <div class="glass p-5">
            <h2 class="font-bold mb-1">{{ __('١. امسح الكود') }}</h2>
            <p class="muted text-xs mb-3">{{ __('افتح تطبيق مصادقة زي Google Authenticator أو Aegis، وامسح الكود ده.') }}</p>
            <div class="flex justify-center mb-3">
                <img src="{{ route('settings.two-factor.qr') }}" alt="{{ __('كود QR') }}" width="260" height="260" style="border-radius:1rem;background:#fff;padding:.5rem">
            </div>
            <p class="muted text-xs mb-1">{{ __('لو الماسح مش شغال، اكتب المفتاح ده في التطبيق:') }}</p>
            <code class="glass block px-3 py-2 text-sm text-center break-all" dir="ltr">{{ $secret }}</code>
        </div>

        <div class="glass p-5">
            <h2 class="font-bold mb-1">{{ __('٢. اكتب الكود اللي ظهر') }}</h2>
            <p class="muted text-xs mb-3">{{ __('كده بنتأكد إن التطبيق شغال قبل ما نقفل عليك الدخول.') }}</p>
            <form method="POST" action="{{ route('settings.two-factor.confirm') }}" class="space-y-3">
                @csrf
                <div class="field-wrap"><x-icon name="lock" :size="20"/><input name="code" required inputmode="numeric" autocomplete="one-time-code" dir="ltr" class="field" placeholder="{{ __('الكود') }}"></div>
                @error('code')<p class="text-xs" style="color:#fb7185">{{ $message }}</p>@enderror
                <button class="btn"><x-icon name="check" :size="18"/>{{ __('شغّله') }}</button>
            </form>
        </div>
    @else
        <div class="glass p-5">
            <h2 class="font-bold mb-1">{{ __('خطوة تانية عند الدخول') }}</h2>
            <p class="muted text-xs mb-4">{{ __('بعد الباسورد، هيتطلب كود من تطبيق المصادقة على تليفونك. لو حد عرف الباسورد لوحده، مش هيقدر يدخل.') }}</p>
            <form method="POST" action="{{ route('settings.two-factor.enable') }}">
                @csrf
                <button class="btn"><x-icon name="shield" :size="18"/>{{ __('فعّل التحقق بخطوتين') }}</button>
            </form>
        </div>
    @endif
</div>
@endsection
