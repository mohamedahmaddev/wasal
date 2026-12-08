<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_site_answers_with_a_picture_for_link_previews(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('property="og:image"', false);
        $response->assertSee('og/wasal-og.png?v=', false);
        $response->assertSee('og:image:width" content="1200"', false);
        $response->assertSee('og:image:height" content="630"', false);
        $response->assertSee('name="twitter:card" content="summary_large_image"', false);
        $response->assertSee('property="og:title" content="'.__('وصال — منصة التواصل العربي').'"', false);
    }

    public function test_the_preview_picture_is_absolute_and_the_file_is_there(): void
    {
        $response = $this->get('/login');

        preg_match('/property="og:image" content="([^"]+)"/', $response->getContent(), $matches);

        $this->assertNotEmpty($matches[1] ?? null);
        $this->assertStringStartsWith('http', $matches[1]);
        $this->assertFileExists(public_path('og/wasal-og.png'));

        [$width, $height] = getimagesize(public_path('og/wasal-og.png'));
        $this->assertSame([1200, 630], [$width, $height]);
    }

    public function test_a_page_with_no_picture_of_its_own_still_gets_the_site_card(): void
    {
        $html = view('partials.og', [
            'ogTitle' => 'بوست من غير صورة',
            'ogDescription' => 'كلام مكتوب بس',
            'ogUrl' => 'https://wasal-45zl.onrender.com/posts/9',
        ])->render();

        $this->assertStringContainsString('og/wasal-og.png?v=', $html);
        $this->assertStringContainsString('property="og:image:width" content="1200"', $html);
        $this->assertStringContainsString('name="twitter:card" content="summary_large_image"', $html);
    }
}
