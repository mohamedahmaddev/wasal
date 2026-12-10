<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountEraser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The throwaway accounts we made while building the site. They are shaped the
 * same way: an @example.com address (no mail can ever reach it), nothing
 * posted, nobody following, nothing said. Anything that does not match all of
 * that is left alone and reported, because it might be a real person's.
 *
 * Also clears the bell entries a test account left on real accounts, so a
 * person's notifications are only ever about people who are still there.
 */
class TestAccounts extends Command
{
    protected $signature = 'wasal:test-accounts
        {--purge : Delete the ones that pass every check}
        {--inspect= : List who the bell entries on this username came from}
        {--forget-url=* : With --inspect, delete the entries whose link is one of these paths}';

    protected $description = 'Report (or with --purge, remove) throwaway @example.com accounts and the bell entries they left';

    public function handle(AccountEraser $eraser): int
    {
        if (is_string($this->option('inspect')) && $this->option('inspect') !== '') {
            return $this->inspect((string) $this->option('inspect'));
        }

        $candidates = User::query()
            ->whereRaw('lower(email) like ?', ['%@example.com'])
            ->orderBy('id')
            ->get();

        if ($candidates->isEmpty()) {
            $this->info('No @example.com accounts.');

            return self::SUCCESS;
        }

        $rows = [];
        $clean = [];

        foreach ($candidates as $user) {
            $posts = $user->posts()->withArchived()->count();
            $followers = DB::table('follows')->where('followed_id', $user->id)->count();
            $messages = DB::table('messages')->where('sender_id', $user->id)->count();

            $isClean = $posts === 0 && $followers === 0 && $messages === 0;
            $clean[] = $isClean ? $user : null;

            $rows[] = [
                $user->id,
                '@'.$user->username,
                $user->email,
                $posts,
                $followers,
                $messages,
                $isClean ? 'test account' : 'KEPT (has activity)',
            ];
        }

        $this->table(['id', 'handle', 'email', 'posts', 'followers', 'messages', 'verdict'], $rows);

        $ids = $candidates->pluck('id')->all();
        $left = $this->bellEntriesFrom($ids);

        $this->line(count($ids).' @example.com account(s); '.$left.' bell entr(y/ies) on other accounts came from them.');

        if (! $this->option('purge')) {
            $this->info('Nothing deleted. Run with --purge to remove the ones marked "test account".');

            return self::SUCCESS;
        }

        $removedBells = $this->bellEntriesFrom($ids, delete: true);
        $this->info('Deleted '.$removedBells.' bell entr(y/ies) that came from a test account.');

        $deleted = 0;
        foreach (array_filter($clean) as $user) {
            $eraser->erase($user);
            $deleted++;
            $this->line('erased @'.$user->username);
        }

        $kept = $candidates->count() - $deleted;
        $this->info('Erased '.$deleted.' test account(s).'.($kept > 0 ? ' Kept '.$kept.' with activity; check them by hand.' : ''));

        return self::SUCCESS;
    }

    /** Bell entries on anybody's account that a test account put there. */
    private function bellEntriesFrom(array $actorIds, bool $delete = false): int
    {
        if ($actorIds === []) {
            return 0;
        }

        $query = DB::table('notifications')->where(function ($q) use ($actorIds) {
            foreach ($actorIds as $id) {
                // The key is text in the JSON, so the id goes in as text too.
                $q->orWhereRaw($this->jsonPath('actor_id', $q).' = ?', [(string) $id]);
            }
        });

        if ($delete) {
            return $query->delete();
        }

        return $query->count();
    }

    /** Who a person's bell entries actually came from, by handle. */
    private function inspect(string $username): int
    {
        $user = User::query()->whereRaw('lower(username) = ?', [mb_strtolower($username)])->first();

        if ($user === null) {
            $this->error('No such user: '.$username);

            return self::FAILURE;
        }

        $counts = [];

        foreach (DB::table('notifications')->where('notifiable_id', $user->id)->pluck('data') as $data) {
            $row = json_decode((string) $data, true) ?: [];
            $actor = (string) ($row['actor_id'] ?? '-');
            $counts[$actor] = ($counts[$actor] ?? 0) + 1;
        }

        arsort($counts);

        $rows = [];
        foreach ($counts as $actorId => $count) {
            $actor = $actorId === '-' ? null : User::find((int) $actorId);
            $rows[] = [
                $actorId,
                $actor?->username ?? '(none)',
                $actor?->name ?? '',
                $actor?->email ?? '',
                $count,
                $actor?->isTestAccount() ? 'test' : '',
            ];
        }

        $this->table(['actor_id', 'handle', 'name', 'email', 'entries', 'test?'], $rows);
        $this->line($user->username.' has '.array_sum($counts).' bell entr(y/ies).');

        // Every entry on its own, so the message and the link can be read.
        $each = [];
        foreach (DB::table('notifications')->where('notifiable_id', $user->id)->orderByDesc('created_at')->get() as $n) {
            $row = json_decode((string) $n->data, true) ?: [];
            $each[] = [
                substr((string) $n->created_at, 0, 16),
                (string) ($row['kind'] ?? ''),
                mb_substr((string) ($row['message'] ?? ''), 0, 40),
                (string) ($row['url'] ?? ''),
                (string) ($row['actor_id'] ?? '-'),
            ];
        }

        $this->table(['created', 'kind', 'message', 'url', 'actor'], $each);

        $forget = array_values(array_filter((array) $this->option('forget-url'), fn ($u) => is_string($u) && $u !== ''));

        if ($forget === []) {
            return self::SUCCESS;
        }

        $removed = 0;
        foreach ($forget as $url) {
            $removed += DB::table('notifications')
                ->where('notifiable_id', $user->id)
                ->whereRaw($this->jsonPath('url', DB::table('notifications')).' = ?', [$url])
                ->delete();
            $this->line('forgot '.$removed.' entr(y/ies) pointing at '.$url);
        }

        $this->info('Deleted '.$removed.' bell entr(y/ies) on @'.$user->username.'.');

        return self::SUCCESS;
    }

    private function jsonPath(string $key, $query): string
    {
        return match ($query->getConnection()->getDriverName()) {
            'sqlite' => "cast(json_extract(data, '$.$key') as text)",
            'pgsql' => "data::json->>'$key'",
            default => "json_unquote(json_extract(data, '$.$key'))",
        };
    }
}
