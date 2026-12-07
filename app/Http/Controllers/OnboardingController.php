<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\InteractionService;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The first five minutes. A brand new account lands here instead of a feed it
 * has nothing in: a photo, a short bio and a few people to follow, all on one
 * page, skippable in one tap.
 */
class OnboardingController extends Controller
{
    public function __construct(private UserRepositoryInterface $users) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->onboarded_at !== null) {
            return redirect()->route('feed');
        }

        return view('onboarding.index', [
            'user' => $user,
            'suggestions' => $this->users->suggestionsFor($user, 6),
        ]);
    }

    public function store(Request $request, ProfileService $profiles, InteractionService $interactions): RedirectResponse
    {
        $data = $request->validate([
            'bio' => ['nullable', 'string', 'max:160'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:12288'],
            'follow' => ['nullable', 'array', 'max:30'],
            'follow.*' => ['integer', 'exists:users,id'],
        ]);

        $user = $request->user();

        if (filled($data['bio'] ?? null)) {
            $user->forceFill(['bio' => trim($data['bio'])])->save();
        }

        if ($request->hasFile('avatar')) {
            $profiles->updateAvatar($user, $request->file('avatar'));
        }

        foreach (array_unique($data['follow'] ?? []) as $id) {
            $target = User::find($id);

            if ($target === null || $target->id === $user->id) {
                continue;
            }

            if (! $user->isFollowing($target)) {
                $interactions->toggleFollow($user, $target);
            }
        }

        $this->finish($user);

        return redirect()->route('feed')->with('status', __('تمام! بروفايلك جاهز 🎉'));
    }

    public function skip(Request $request): RedirectResponse
    {
        $this->finish($request->user());

        return redirect()->route('feed')->with('status', __('أهلاً بيك في وصال! 🎉'));
    }

    private function finish(User $user): void
    {
        if ($user->onboarded_at === null) {
            $user->forceFill(['onboarded_at' => now()])->save();
        }
    }
}
