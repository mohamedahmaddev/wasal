<?php

namespace App\Http\Controllers;

use App\Models\Media;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves uploads stored in the database with a long-lived cache header, so a
 * browser fetches each file once and reuses it on every later visit.
 */
class MediaController extends Controller
{
    public function show(Request $request, Media $media): Response
    {
        $etag = '"'.$media->id.'-'.$media->byte_size.'"';

        $headers = [
            'Content-Type' => $media->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response('', 304, $headers);
        }

        $bytes = $media->bytes();

        return response($bytes, 200, $headers + ['Content-Length' => (string) strlen($bytes)]);
    }
}
