<?php

namespace App\Support;

use App\Models\User;
use App\Services\MediaService;
use Illuminate\Database\Eloquent\Model;

/** Turns the reaction rows of one post or comment into what the app renders. */
class ReactionSummary
{
    /** @return array{counts: array<string,int>, total: int, mine: ?string, people: array<int, array<string, mixed>>} */
    public static function for(Model $target, ?User $me): array
    {
        $rows = $target->relationLoaded('reactions')
            ? $target->reactions
            : $target->reactions()->with('user')->get();

        $counts = [];
        $mine = null;
        $people = [];

        foreach ($rows as $row) {
            $counts[$row->emoji] = ($counts[$row->emoji] ?? 0) + 1;
            if ($me !== null && $row->user_id === $me->id) {
                $mine = $row->emoji;
            }
            $people[] = [
                'name' => $row->user?->name,
                'username' => $row->user?->username,
                'avatar' => MediaService::signedUrlFor($row->user?->avatar),
                'emoji' => $row->emoji,
            ];
        }

        arsort($counts);

        return [
            'counts' => $counts,
            'total' => count($rows),
            'mine' => $mine,
            'people' => array_slice($people, 0, 30),
        ];
    }
}
