<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.dashboard', [
            'stats' => [
                'users' => User::count(),
                'posts' => Post::count(),
                'comments' => Comment::count(),
                'likes' => Like::count(),
                'stories' => Story::count(),
                'messages' => Message::count(),
                'reports_pending' => Report::whereNull('reviewed_at')->count(),
            ],
            'latestUsers' => User::latest()->take(5)->get(),
        ]);
    }

    public function users(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
            ->withCount(['posts', 'followers'])
            ->latest()
            ->paginate(20);

        return view('admin.users', ['users' => $users, 'q' => $q]);
    }

    public function toggleAdmin(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'مينفعش تشيل أدمن نفسك.');

        $user->forceFill(['is_admin' => ! $user->is_admin])->save();

        return back()->with('status', __('صلاحيات الأدمن اتحدثت.'));
    }

    public function destroyUser(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'مينفعش تمسح حسابك من هنا.');

        $user->delete();

        return back()->with('status', __('المستخدم اتمسح.'));
    }

    public function posts(): View
    {
        return view('admin.posts', [
            'posts' => Post::with('user')->withCount(['likes', 'comments'])->latest()->paginate(20),
        ]);
    }

    public function destroyPost(Post $post)
    {
        if ($post->image) {
            Storage::disk('public')->delete($post->image);
        }

        $post->delete();

        return back()->with('status', __('البوست اتمسح.'));
    }

    public function reports(): View
    {
        return view('admin.reports', [
            'reports' => Report::with(['reporter', 'reported'])->latest()->paginate(20),
        ]);
    }

    public function reviewReport(Report $report)
    {
        $report->forceFill(['reviewed_at' => now()])->save();

        return back()->with('status', __('البلاغ اتعلّم كمراجَع.'));
    }
}
