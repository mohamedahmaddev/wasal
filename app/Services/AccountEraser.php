<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Closing an account. The person goes: their posts, comments, stories, saved
 * things and connections. The messages they sent stay where they were, because
 * they belong to the conversation the other person is still part of, but the
 * sender turns into «حساب محذوف» instead of a name and a photo.
 */
class AccountEraser
{
    public function erase(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Their own content. Deleting through the models keeps the media
            // cleanup observer working, so the photos go with them.
            $user->posts()->withArchived()->get()->each->delete();
            $user->comments()->get()->each->delete();
            $user->stories()->get()->each->delete();

            $id = $user->id;

            // Everything that was only ever about them, or their way back in.
            foreach ([
                'saved_posts', 'post_drafts', 'hidden_posts', 'story_views',
                'chat_mutes', 'chat_pins', 'chat_archives', 'story_highlights',
                'api_tokens', 'password_reset_requests',
            ] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table) && DB::getSchemaBuilder()->hasColumn($table, 'user_id')) {
                    DB::table($table)->where('user_id', $id)->delete();
                }
            }

            DB::table('follows')->where('follower_id', $id)->orWhere('followed_id', $id)->delete();
            DB::table('blocks')->where('blocker_id', $id)->orWhere('blocked_id', $id)->delete();
            DB::table('notifications')->where('notifiable_id', $id)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();

            // What is left of the row: no name, no photo, no way back in.
            $user->forceFill([
                'name' => __('حساب محذوف'),
                'username' => 'deleted_'.$id,
                'email' => 'deleted'.$id.'@wasal.invalid',
                'password' => bcrypt(Str::random(48)),
                'bio' => null,
                'avatar' => null,
                'cover' => null,
                'is_admin' => false,
                'remember_token' => null,
                'deleted_at' => now(),
            ])->save();
        });
    }
}
