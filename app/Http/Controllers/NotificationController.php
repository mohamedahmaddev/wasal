<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(20),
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

        $url = (string) ($found->data['url'] ?? '');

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
