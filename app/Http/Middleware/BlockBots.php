<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reject known AI crawlers, scrapers, headless browsers and HTTP libraries.
 */
class BlockBots
{
    private const DENIED = [
        'gptbot', 'chatgpt', 'openai', 'oai-searchbot',
        'claudebot', 'claude-web', 'anthropic',
        'google-extended', 'googleother',
        'ccbot', 'bytespider', 'amazonbot', 'meta-externalagent',
        'perplexitybot', 'diffbot', 'omgili', 'cohere-ai',
        'scrapy', 'python-requests', 'python-urllib', 'aiohttp', 'httpx',
        'curl', 'wget', 'httpclient', 'go-http-client', 'node-fetch',
        'undici', 'axios', 'libwww-perl', 'okhttp',
        'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'selenium',
        'spider', 'crawler',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $ua = strtolower((string) $request->userAgent());

        foreach (self::DENIED as $needle) {
            if ($needle !== '' && str_contains($ua, $needle)) {
                abort(403, 'Automated access is not allowed.');
            }
        }

        // No user agent at all on a write request is a bot signature.
        if ($ua === '' && $request->isMethod('post')) {
            abort(403, 'Automated access is not allowed.');
        }

        return $next($request);
    }
}
