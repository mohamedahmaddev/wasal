<?php

return [
    /*
     * Where user uploads are stored.
     *
     * database - keeps bytes in the media table (free hosts with no disk)
     * disk     - storage/app/public, served through the storage symlink
     */
    'media_driver' => env('MEDIA_DRIVER', 'database'),
];
