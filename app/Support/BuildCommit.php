<?php

namespace App\Support;

/**
 * Which commit this instance is running.
 *
 * RENDER_GIT_COMMIT was the only source while the site lived on Render. A host
 * that simply clones the repo sets no such variable, so fall back to reading
 * the checkout's own .git: /version then still says what is deployed, and a
 * deploy can be verified from outside without signing in.
 */
final class BuildCommit
{
    /** Configured value first, then the checkout, then nothing. */
    public static function current(): string
    {
        $configured = trim((string) config('app.commit', ''));

        return $configured !== '' ? $configured : self::fromGit(base_path());
    }

    /** Short sha of the checkout at $path, or '' when there is no git there. */
    public static function fromGit(string $path): string
    {
        $git = rtrim($path, '/').'/.git';
        $head = @file_get_contents($git.'/HEAD');

        if ($head === false) {
            return '';
        }

        $head = trim($head);

        // A detached HEAD already holds the sha itself.
        if (! str_starts_with($head, 'ref: ')) {
            return preg_match('/^[0-9a-f]{40}$/i', $head) ? substr($head, 0, 7) : '';
        }

        $ref = substr($head, 5);

        // Loose ref: .git/refs/heads/main
        $loose = @file_get_contents($git.'/'.$ref);
        if ($loose !== false && preg_match('/[0-9a-f]{40}/i', $loose, $match)) {
            return substr($match[0], 0, 7);
        }

        // Packed ref: .git/packed-refs
        $packed = @file_get_contents($git.'/packed-refs');
        if ($packed !== false) {
            foreach (explode("\n", $packed) as $line) {
                $parts = preg_split('/\s+/', trim($line));

                if (count($parts) === 2 && $parts[1] === $ref && preg_match('/^[0-9a-f]{40}$/i', $parts[0])) {
                    return substr($parts[0], 0, 7);
                }
            }
        }

        return '';
    }
}
