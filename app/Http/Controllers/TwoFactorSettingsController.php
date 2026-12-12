<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Turning the second step on from the settings page: scan, prove one code, keep
 * the recovery sheet. Turning it off needs the password, because otherwise a
 * borrowed browser is enough to strip the protection away.
 */
class TwoFactorSettingsController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('settings.two-factor', [
            'confirmed' => $user->hasTwoFactor(),
            'secret' => $user->hasTwoFactor() || filled($user->two_factor_secret) ? $user->two_factor_secret : null,
            'recoveryCodes' => session('recovery_codes', []),
        ]);
    }

    /** Start a setup: keep a secret on the account, not enforced until confirmed. */
    public function enable(Request $request): RedirectResponse
    {
        if ($request->user()->hasTwoFactor()) {
            return back()->with('status', __('التحقق بخطوتين شغال بالفعل.'));
        }

        $this->twoFactor->begin($request->user());

        return redirect()->route('settings.two-factor.show');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $codes = $this->twoFactor->confirm($request->user(), $data['code']);

        return redirect()->route('settings.two-factor.show')
            ->with('recovery_codes', $codes)
            ->with('status', __('التحقق بخطوتين بقى شغال. احفظ أكواد الاسترجاع دي في مكان آمن.'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $this->checkPassword($request);

        $user = $request->user();

        if (! $user->hasTwoFactor()) {
            return back()->with('status', __('التحقق بخطوتين مش شغال أصلاً.'));
        }

        $this->twoFactor->disable($user);

        // Taking the second step off is a step down, so everything the second
        // step was protecting ends with it: other browsers and phone tokens.
        $user->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();
        $user->revokeApiTokens();

        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return back()->with('status', __('التحقق بخطوتين اتقفل.'));
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $this->checkPassword($request);

        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());

        return redirect()->route('settings.two-factor.show')
            ->with('recovery_codes', $codes)
            ->with('status', __('أكواد استرجاع جديدة. الأكواد القديمة مابقتش تشتغل.'));
    }

    /** The QR the app scans: the otpauth link, drawn as SVG on the fly. */
    public function qr(Request $request): Response
    {
        $user = $request->user();

        abort_unless(filled($user->two_factor_secret), 404);

        $style = new RendererStyle(260, 2, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(17, 24, 39)));
        $svg = (new Writer(new ImageRenderer($style, new SvgImageBackEnd())))
            ->writeString($this->twoFactor->provisioningUri($user));

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function checkPassword(Request $request): void
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => __('الباسورد مش مظبوط.'),
            ]);
        }
    }
}
