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
        $state = (string) $request->query('state', '');
        $expected = (string) $request->session()->pull('oauth_state', '');

        // Either a link this server signed, or the state it put in the session
        // before sending the browser to Google.
        abort_unless(
            $request->hasValidSignature() || ($expected !== '' && hash_equals($expected, $state)),
            403,
        );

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
            'client_id' => PushCredential::clientId(),
            'client_secret' => PushCredential::clientSecret(),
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

        PushCredential::remember(['refresh_token' => $refresh]);

        return response()->json(['ok' => true, 'stored' => true]);
    }
}
