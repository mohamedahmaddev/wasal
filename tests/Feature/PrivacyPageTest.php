<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Google wants a privacy policy link before the OAuth app can go live. */
class PrivacyPageTest extends TestCase
{
    public function test_the_privacy_page_is_public(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('سياسة الخصوصية')
            ->assertSee('توكن الجهاز');
    }
}
