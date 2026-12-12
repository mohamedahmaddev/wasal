<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Notifications\Notification;

class SocialActivity extends Notification
{
    use Queueable;

    /**
     * The kinds of activity the bell carries. A reader can narrow the list to
     * one of them, so every notification says which one it is.
     */
    public const KINDS = ['like', 'comment', 'reply', 'repost', 'reaction', 'follow', 'event', 'topic', 'mention'];

    public function __construct(
        public string $message,
        public string $url,
        public ?string $kind = null,
        public ?int $actorId = null,
        /** The message before translation, so the reader's own language wins. */
        public ?string $template = null,
        public array $vars = [],
        /**
         * The person a profile link should open, kept as an id rather than a
         * handle: a rename or a deleted account must not break an old entry.
         */
        public ?int $linkUserId = null,
    ) {}

    /**
     * Where an entry in the bell goes, worked out now rather than when it was
     * written. A profile link follows the account's current handle, and an
     * account that is gone sends the reader to the bell instead of a dead page.
     */
    public static function urlFor(array $data): string
    {
        $linkUser = $data['link_user_id'] ?? null;

        if ($linkUser !== null) {
            $user = \App\Models\User::find($linkUser);

            if ($user !== null && $user->deleted_at === null) {
                return route('profile.show', $user, false);
            }

            return route('notifications', [], false);
        }

        return (string) ($data['url'] ?? '');
    }

    /**
     * Narrow a notifications query to one kind. The data column is text on both
     * databases, so each driver needs its own way of reading a key out of it.
     */
    public static function whereKind($query, string $kind)
    {
        return $query->whereRaw(static::jsonPath('kind', $query).' = ?', [$kind]);
    }

    /** Narrow a notifications query to one page (the post, profile or chat). */
    public static function whereUrl($query, string $url)
    {
        return $query->whereRaw(static::jsonPath('url', $query).' = ?', [$url]);
    }

    /** Narrow a notifications query to the person who did the thing. */
    public static function whereActor($query, int $actorId)
    {
        // Text against text, like exceptActors: Postgres will not compare a
        // json field to a number.
        return $query->whereRaw(static::jsonPath('actor_id', $query).' = ?', [(string) $actorId]);
    }

    /** Leave out what people on the list did; notices with no actor stay. */
    public static function exceptActors($query, $ids)
    {
        // Compared as text on every database: Postgres hands the actor id back
        // as text, and "text NOT IN (5)" is an error there, not a mismatch. A
        // blocked list used to take the whole page down with it.
        $ids = collect($ids)->map(fn ($i) => (string) $i)->values()->all();

        if ($ids === []) {
            return $query;
        }

        $path = static::jsonPath('actor_id', $query);
        $marks = implode(',', array_fill(0, count($ids), '?'));

        return $query->whereRaw("($path IS NULL OR $path NOT IN ($marks))", $ids);
    }

    private static function jsonPath(string $key, $query): string
    {
        return match ($query->getConnection()->getDriverName()) {
            'sqlite' => "CAST(json_extract(data, '$.$key') AS TEXT)",
            'pgsql' => "(data::json->>'$key')",
            // MySQL and MariaDB read the same text as JSON with this pair. The
            // old code assumed Postgres for everything that was not SQLite, so
            // any other database got a cast it does not have and the whole
            // notification query failed.
            default => "json_unquote(json_extract(data, '$.$key'))",
        };
    }

    /**
     * A throwaway account poking at the site must not ring a real person's
     * bell. The check lives here so every notification path is covered, not
     * only the ones that go through the listener.
     */
    /**
     * One place decides whether a bell entry is written at all, so a path that
     * builds the notification by hand cannot skip the reader's settings: the
     * kind they turned off, a person they muted, and a block either way.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! $notifiable instanceof \App\Models\User) {
            return true;
        }

        if ($this->kind !== null && \App\Services\NotificationPrefs::isMuted($notifiable, $this->kind)) {
            return false;
        }

        if ($this->actorId === null) {
            return true;
        }

        $actor = \App\Models\User::find($this->actorId);

        if ($actor === null) {
            return true;
        }

        if ($actor->isTestAccount()) {
            return false;
        }

        if ($actor->id !== $notifiable->id
            && ($notifiable->hasMuted($actor) || $notifiable->hasBlocked($actor) || $actor->hasBlocked($notifiable))) {
            return false;
        }

        return true;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return array_filter([
            'message' => $this->message,
            'url' => $this->url,
            'kind' => $this->kind,
            'actor_id' => $this->actorId,
            'link_user_id' => $this->linkUserId,
            'template' => $this->template,
            'vars' => $this->vars ?: null,
        ], fn ($value) => $value !== null);
    }
}
