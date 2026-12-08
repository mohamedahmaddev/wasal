<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Firebase Cloud Messaging over HTTP v1, which is what wakes a phone when the
 * app is closed. The service account sits in one env var (base64 JSON) because
 * a private key never belongs in the repository. Without it the site still
 * works, it just has no push to send.
 */
class FcmService
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    /** @return array{client_email:string,private_key:string,project_id:string}|null */
    public function credentials(): ?array
    {
        $raw = trim((string) config('services.firebase.credentials'));

        if ($raw === '') {
            return null;
        }

        // Either the downloaded file itself or its base64, so the key can be
        // pasted into a dashboard as-is without a conversion step.
        $json = str_starts_with($raw, '{') ? $raw : base64_decode($raw, true);
        $data = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($data) || empty($data['client_email']) || empty($data['private_key'])) {
            return null;
        }

        $data['project_id'] = $data['project_id'] ?? (string) config('services.firebase.project_id');

        return empty($data['project_id']) ? null : $data;
    }

    public function send(string $deviceToken, string $title, string $body, array $data = []): bool
    {
        $credentials = $this->credentials();

        if ($credentials === null || $deviceToken === '') {
            return false;
        }

        $access = $this->accessToken($credentials);

        if ($access === null) {
            return false;
        }

        $response = Http::withToken($access)->acceptJson()->post(
            'https://fcm.googleapis.com/v1/projects/'.$credentials['project_id'].'/messages:send',
            [
                'message' => [
                    'token' => $deviceToken,
                    // A notification payload is drawn by the phone itself, which
                    // is the whole point: it arrives with the app closed.
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map(fn ($value) => (string) $value, $data),
                    'android' => ['priority' => 'high'],
                ],
            ],
        );

        return $response->successful();
    }

    /** @param array{client_email:string,private_key:string,project_id:string} $credentials */
    private function accessToken(array $credentials): ?string
    {
        $cacheKey = 'fcm_access:'.$credentials['client_email'];
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $header = $this->encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $claims = $this->encode([
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        $signature = '';
        $signed = openssl_sign($header.'.'.$claims, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);

        if (! $signed) {
            return null;
        }

        $response = Http::asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $header.'.'.$claims.'.'.$this->encode($signature),
        ]);

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            return null;
        }

        Cache::put($cacheKey, $token, now()->addMinutes(50));

        return $token;
    }

    /** base64url of a JSON part of the JWT, or of the raw signature bytes. */
    private function encode(array|string $value): string
    {
        $raw = is_array($value) ? (string) json_encode($value) : $value;

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
