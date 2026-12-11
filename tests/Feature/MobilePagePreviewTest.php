<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The link people share for the app should show the app, not a bare URL. */
class MobilePagePreviewTest extends TestCase
{
    public function test_the_download_page_carries_its_own_preview(): void
    {
        $this->get('/mobile')->assertOk()
            ->assertSee('property="og:title" content="تطبيق وصال للأندرويد"', false)
            ->assertSee('property="og:url" content="'.route('app.download').'"', false)
            ->assertSee('icons/icon-512.png', false);
    }
}
