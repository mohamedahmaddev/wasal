<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocalStylesheetTest extends TestCase
{
    public function test_public_templates_use_the_local_stylesheet_instead_of_the_tailwind_script(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('/css/wasal-tailwind.css?', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->get('/wasal-test-page-not-found')->assertNotFound()
            ->assertSee('/css/wasal-tailwind.css?', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
        $this->assertStringContainsString('.flex{display:flex}', file_get_contents(public_path('css/wasal-tailwind.css')));
    }
}
