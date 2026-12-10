<?php

return [
    /*
     * Where user uploads are stored.
     *
     * database - keeps bytes in the media table (free hosts with no disk)
     * disk     - storage/app/public, served through the storage symlink
     */
    'media_driver' => env('MEDIA_DRIVER', 'database'),

    /*
     * Quotas for database-backed uploads, in bytes. 0 disables a cap.
     * 50 MB per account, 400 MB for the whole table on the free plan.
     */
    'media_user_cap_bytes' => (int) env('MEDIA_USER_CAP_BYTES', 50 * 1024 * 1024),
    'media_total_cap_bytes' => (int) env('MEDIA_TOTAL_CAP_BYTES', 400 * 1024 * 1024),

    /*
     * The Android build is published as a GitHub release, never served from
     * this host: a hundred megabytes per install used up the free bandwidth
     * and took the whole workspace down. The site only points at it, so this
     * is the one place a new build is announced to the download page and its
     * tests.
     */
    'apk' => [
        'url' => 'https://github.com/mohamedahmaddev/wasal/releases/download/app-signed-20261210a/app-release.apk',
        'bytes' => 64006354,
        'at' => 1796901456,
        'version' => '1.0.1',
    ],
];
