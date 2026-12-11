<?php

namespace App\Http\Controllers;

use App\Notifications\SocialActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $kind = $request->query('type');
        $kind = is_string($kind) && in_array($kind, SocialActivity::KINDS, true) ? $kind : null;
        $unread = $request->boolean('unread');

        $query = SocialActivity::exceptActors($request->user()->notifications(), $request->user()->blockedUserIds());

        if ($kind !== null) {
            SocialActivity::whereKind($query, $kind);
        }

        if ($unread) {
            $query->whereNull('read_at');
        }

        $page = $query->paginate(20)->withQueryString();

        // The bell shows the face of whoever did it, so load the actors once.
        $actors = \App\Models\User::whereIn('id', collect($page->items())
            ->map(fn ($n) => $n->data['actor_id'] ?? null)
            ->filter()->unique()->values()->all())->get()->keyBy('id');

        // Ten people liking the same post is one piece of news, not ten rows.
        $rows = [];
        foreach ($page->items() as $n) {
            $kindOf = (string) ($n->data['kind'] ?? '');
            $key = in_array($kindOf, ['like', 'reaction'], true)
                ? $kindOf.'|'.(string) ($n->data['url'] ?? '')
                : 'id|'.$n->id;

            if (isset($rows[$key])) {
                $rows[$key]['others']++;
                $rows[$key]['unread'] = $rows[$key]['unread'] || $n->read_at === null;
                continue;
            }

            $rows[$key] = ['n' => $n, 'others' => 0, 'unread' => $n->read_at === null];
        }

        return view('notifications.index', [
            'notifications' => $page,
            'rows' => $rows,
            'actors' => $actors,
            'kind' => $kind,
            'unread' => $unread,
        ]);
    }

    /**
     * Opening a notification is reading it. The link is the bell's own link, so
     * marking it here is what makes the unread count mean something.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $found = $request->user()->notifications()->whereKey($notification)->firstOrFail();

        if ($found->read_at === null) {
            $found->markAsRead();
        }

        // Worked out now, so a renamed or deleted account cannot leave a dead link.
        $url = \App\Notifications\SocialActivity::urlFor((array) $found->data);

        // Older notifications stored a full link with a host; keep the path and
        // drop the host, so a link written on one domain still lands here.
        if (preg_match('#^https?://[^/]+(/.*)$#', $url, $m)) {
            $url = $m[1];
        }

        // Only ever send the reader to a path on this site.
        if ($url === '' || ! str_starts_with($url, '/')) {
            return redirect()->route('notifications');
        }

        return redirect($url);
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
