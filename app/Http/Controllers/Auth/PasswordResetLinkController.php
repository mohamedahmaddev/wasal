<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetRequest;
use App\Models\User;
use App\Support\HumanCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.forgot-password', HumanCheck::issue($request));
    }

    public function store(Request $request): RedirectResponse
    {
        HumanCheck::verify($request);

        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // The free plan has no mailer, so a reset link would go nowhere and the
        // person would sit waiting for an email that never comes. Record the ask
        // instead and let the admin hand out a temporary password.
        if (config('mail.default') === 'log') {
            $user = User::where('email', $request->input('email'))->first();

            if ($user) {
                PasswordResetRequest::create([
                    'user_id' => $user->id,
                    'identifier' => $user->username,
                    'ip' => $request->ip(),
                ]);
            }

            return back()->with('status', __('وصلنا طلبك. مفيش إيميل بيتبعت من الموقع دلوقتي، فالإدارة هتعملك باسورد مؤقت وتبعتلك به.')); 
        }

        // Always answer the same way, so the page cannot be used to discover
        // which addresses have accounts on wasal.
        Password::sendResetLink($request->only('email'));

        return back()->with('status', __('لو الإيميل ده متسجل عندنا، بعتنالك لينك لإعادة تعيين الباسورد. شوف الإيميل (وكمان الـ spam).'));
    }
}
