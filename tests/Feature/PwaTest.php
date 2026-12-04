<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_is_installable(): void
    {
        $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('وصال', $m['name']);
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('rtl', $m['dir']);
        $this->assertNotEmpty($m['start_url']);
        $sizes = collect($m['icons'])->pluck('sizes')->all();
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', collect($m['icons'])->pluck('purpose')->all());

        foreach ($m['icons'] as $icon) {
            $file = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($file);
            [$w, $h] = getimagesize($file);
            $this->assertSame($icon['sizes'], $w.'x'.$h);
        }
    }

    public function test_service_worker_never_caches_pages_and_has_an_offline_fallback(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("req.mode === 'navigate'", $sw);
        $this->assertStringContainsString("caches.match('/offline.html')", $sw);
        $this->assertStringNotContainsString("cache.put(req", explode("req.mode === 'navigate'", $sw)[1] === '' ? '' : explode('// Static files only', $sw)[0]);
        $this->assertStringContainsString("addEventListener('push'", $sw);
        $this->assertFileExists(public_path('offline.html'));
    }

    public function test_pages_link_the_manifest_and_register_the_worker(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('feed'))->assertOk()->getContent();

        $this->assertStringContainsString('rel="manifest" href="/manifest.webmanifest"', $html);
        $this->assertStringContainsString('name="theme-color"', $html);
        $this->assertStringContainsString("serviceWorker.register('/sw.js')", $html);
        $this->assertStringContainsString('apple-touch-icon', $html);
    }
}
