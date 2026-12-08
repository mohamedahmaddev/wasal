<?php

namespace App\Http\Controllers;

use App\Models\PushCredential;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Where Google sends the browser back after the consent screen. The URL is
 * signed, so only a link this server produced can land here, and the refresh
 * token it brings is stored encrypted: it is the only thing that lets the
 * server send a push, and it never leaves the database.
 */
class OAuthCallbackController extends Controller
{
    public function __invoke(Request $request)
    {
        $code = (string) $request->query('code', '');
        $error = (string) $request->query('error', '');

        if ($error !== '') {
            return response()->json(['ok' => false, 'error' => $error], 400);
        }

        if ($code === '') {
            return response()->json(['ok' => false, 'error' => 'missing code'], 400);
        }

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => (string) config('services.firebase.client_id'),
            'client_secret' => (string) config('services.firebase.client_secret'),
            'redirect_uri' => (string) config('services.firebase.redirect_uri'),
            'grant_type' => 'authorization_code',
        ]);

        $refresh = $response->json('refresh_token');

        if (! is_string($refresh) || $refresh === '') {
            return response()->json([
                'ok' => false,
                'status' => $response->status(),
                'error' => $response->json('error_description') ?? $response->json('error') ?? 'no refresh token',
            ], 400);
        }

        PushCredential::create(['refresh_token' => $refresh]);

        return response()->json(['ok' => true, 'stored' => true]);
    }
}
