<?php

namespace App\Http\Controllers;

use App\Models\PushCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Starts the consent screen: the browser goes to Google, the user approves
 * push-only access, and Google comes back to the callback with a code.
 */
class OAuthStartController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        $clientId = PushCredential::clientId();

        abort_if($clientId === '', 400, 'No Google client id is set.');

        $state = Str::random(40);
        session(['oauth_state' => $state]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => (string) config('services.firebase.redirect_uri'),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]));
    }
}
