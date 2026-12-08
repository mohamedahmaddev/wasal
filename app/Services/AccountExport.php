<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Everything the site holds about one person, in a shape they can read and
 * keep. Photos and voice notes are listed by their address rather than packed
 * inside, so the file stays small enough to open.
 */
class AccountExport
{
    public function for(User $user): array
    {
        $id = $user->id;

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'bio' => $user->bio,
                'joined_at' => $user->created_at?->toIso8601String(),
                'email_verified' => $user->email_verified_at !== null,
            ],
            'counts' => [
                'posts' => $user->posts()->withArchived()->count(),
                'comments' => $user->comments()->count(),
                'stories' => $user->stories()->count(),
                'messages_sent' => DB::table('messages')->where('sender_id', $id)->count(),
                'followers' => DB::table('follows')->where('followed_id', $id)->count(),
                'following' => DB::table('follows')->where('follower_id', $id)->count(),
            ],
            'posts' => $user->posts()->withArchived()->latest()->get()->map(fn ($p) => [
                'body' => $p->body,
                'image' => $p->image,
                'created_at' => $p->created_at?->toIso8601String(),
            ])->all(),
            'comments' => $user->comments()->latest()->get()->map(fn ($c) => [
                'body' => $c->body,
                'audio' => $c->audio,
                'created_at' => $c->created_at?->toIso8601String(),
            ])->all(),
            'stories' => $user->stories()->latest()->get()->map(fn ($s) => [
                'body' => $s->body,
                'image' => $s->image,
                'video' => $s->video,
                'created_at' => $s->created_at?->toIso8601String(),
            ])->all(),
            'messages_sent' => DB::table('messages')
                ->where('sender_id', $id)
                ->orderByDesc('id')
                ->limit(2000)
                ->get(['body', 'kind', 'image', 'audio', 'video', 'created_at'])
                ->map(fn ($m) => [
                    'body' => $m->body,
                    'kind' => $m->kind,
                    'image' => $m->image,
                    'audio' => $m->audio,
                    'video' => $m->video,
                    'sent_at' => $m->created_at,
                ])->all(),
        ];
    }
}
