<?php

namespace Tests\Feature;

use Tests\TestCase;

class LinkPreviewTest extends TestCase
{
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
}
