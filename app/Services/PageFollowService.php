<?php

namespace App\Services;

use App\Models\Page;
use App\Models\User;

/**
 * Following a page. The website and the app used to keep two copies of this
 * rule and they had already drifted, so it lives here once and both call it.
 */
class PageFollowService
{
    /**
     * Follow the page, or stop following it, and say where it stands now.
     *
     * @return array{following: bool, count: int}
     */
    public function toggle(Page $page, User $me): array
    {
        // syncWithoutDetaching keeps a second press from writing a duplicate row.
        $following = ! $page->isFollowedBy($me);

        if ($following) {
            $page->followers()->syncWithoutDetaching([$me->id]);
        } else {
            $page->followers()->detach($me->id);
        }

        return ['following' => $following, 'count' => $page->followers()->count()];
    }
}
