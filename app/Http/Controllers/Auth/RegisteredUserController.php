<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\HumanCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Support\WelcomeNewUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.register', HumanCheck::issue($request));
    }

    public function store(Request $request): RedirectResponse
    {
        HumanCheck::verify($request);

        // A handle is always stored lowercase, so nobody can hold @Sara next to @sara.
        $request->merge(['username' => User::normalizeUsername((string) $request->input('username'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        // The first account ever registered becomes the admin.
        if (! User::where('is_admin', true)->exists()) {
            $user->forceFill(['is_admin' => true])->save();
        }

        WelcomeNewUser::send($user);

        Auth::login($user);

        // A fresh account has an empty feed. The welcome screen is where it gets
        // a photo, a bio and a few people to follow before the feed makes sense.
        return redirect()->route('welcome');
    }
}
