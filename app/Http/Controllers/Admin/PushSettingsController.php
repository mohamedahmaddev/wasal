<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushCredential;
use App\Services\FcmService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Where the push credential is put in. It goes in the database, encrypted,
 * instead of a dashboard env var, so the person who owns the project can hand
 * the server its key from inside the site.
 */
class PushSettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.push', [
            'lastProbe' => Cache::get('push_probe'),
            'hasKey' => PushCredential::serviceAccount() !== null,
            'hasClient' => PushCredential::clientId() !== '',
            'hasRefresh' => (bool) PushCredential::current()?->refresh_token,
            'configured' => app(FcmService::class)->configured(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service_account' => ['nullable', 'string', 'max:20000'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $values = [];

        $raw = trim((string) ($data['service_account'] ?? ''));
        if ($raw !== '') {
            $json = json_decode($raw, true);

            if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
                return back()->withErrors([
                    'service_account' => __('ده مش مفتاح خدمة صالح: لازم يكون ملف JSON فيه client_email و private_key.'),
                ]);
            }

            $values['service_account'] = $raw;
        }

        if (! empty($data['client_id'])) {
            $values['client_id'] = trim((string) $data['client_id']);
        }

        if (! empty($data['client_secret'])) {
            $values['client_secret'] = trim((string) $data['client_secret']);
        }

        if ($values === []) {
            return back()->withErrors(['service_account' => __('مفيش حاجة اتحفظت.')]);
        }

        PushCredential::remember($values);

        return back()->with('status', __('اتحفظ ✅'));
    }

    /** Send one real message and say what Google answered, so auth is proven. */
    public function test(Request $request, FcmService $fcm): RedirectResponse
    {
        $data = $request->validate(['token' => ['nullable', 'string', 'max:4096']]);

        $this->runProbe($fcm, trim((string) ($data['token'] ?? '')));

        return back();
    }

    /** A POST because diagnostics can send a real notification. */
    public function probe(Request $request, FcmService $fcm): JsonResponse
    {
        $data = $request->validate(['token' => ['nullable', 'string', 'max:4096']]);

        return response()->json($this->runProbe($fcm, trim((string) ($data['token'] ?? ''))));
    }

    /** @return array{ok:bool,status:int,error:?string,project:string} */
    private function runProbe(FcmService $fcm, string $token): array
    {
        $token = $token !== '' ? $token : 'probe-'.Str::random(24);

        $result = $fcm->probe($token) + [
            'project' => $fcm->projectIdForDiagnostics(),
        ];

        Cache::put('push_probe', $result, now()->addMinutes(30));
        Log::info('push probe', $result);

        return $result;
    }
}
