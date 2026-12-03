<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Queries\AdminQueries;
use App\Services\PostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private AdminQueries $queries) {}

    public function index(): View
    {
        return view('admin.dashboard', [
            'stats' => $this->queries->stats(),
            'latestUsers' => $this->queries->latestUsers(),
        ]);
    }

    public function users(Request $request): View
    {
        $q = (string) $request->query('q', '');

        return view('admin.users', ['users' => $this->queries->users($q), 'q' => trim($q)]);
    }

    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, __('مينفعش تشيل أدمن نفسك.'));

        $user->forceFill(['is_admin' => ! $user->is_admin])->save();

        return back()->with('status', __('صلاحيات الأدمن اتحدثت.'));
    }

    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, __('مينفعش تمسح حسابك من هنا.'));

        $user->delete();

        return back()->with('status', __('المستخدم اتمسح.'));
    }

    public function posts(): View
    {
        return view('admin.posts', ['posts' => $this->queries->posts()]);
    }

    public function destroyPost(Post $post, PostService $posts): RedirectResponse
    {
        $posts->delete($post);

        return back()->with('status', __('البوست اتمسح.'));
    }

    public function reports(): View
    {
        return view('admin.reports', ['reports' => $this->queries->reports()]);
    }

    public function reviewReport(Report $report): RedirectResponse
    {
        $report->forceFill(['reviewed_at' => now()])->save();

        return back()->with('status', __('البلاغ اتعلّم كمراجَع.'));
    }
}
