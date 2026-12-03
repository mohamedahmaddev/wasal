<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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

        // Always answer the same way, so the page cannot be used to discover
        // which addresses have accounts on wasal.
        Password::sendResetLink($request->only('email'));

        return back()->with('status', __('لو الإيميل ده متسجل عندنا، بعتنالك لينك لإعادة تعيين الباسورد. شوف الإيميل (وكمان الـ spam).'));
    }
}
