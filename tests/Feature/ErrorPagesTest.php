<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    /** An unknown URL has to land on our own page, not Laravel's English one. */
    public function test_unknown_url_renders_the_arabic_not_found_page(): void
    {
        $response = $this->get('/this-page-does-not-exist');

        $response->assertNotFound();
        $response->assertSee('الصفحة مش موجودة');
        $response->assertSee('رجوع للرئيسية');
    }

    /**
     * Every error view must render. The 419 page once held a tuple where PHP
     * needs an array, which only showed up as a 500 when the view was rendered.
     */
    public function test_every_error_view_renders(): void
    {
        foreach (['403', '404', '419', '429', '500', '503'] as $code) {
            $html = view("errors.$code")->render();

            $this->assertStringContainsString($code, $html, "error page $code is missing its code");
            $this->assertStringContainsString('رجوع للرئيسية', $html, "error page $code is missing the way home");
        }
    }
}
