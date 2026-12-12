<?php

namespace Tests\Feature;

use App\Support\Icons;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A name the icon set does not know draws nothing at all: a button with an
 * invisible label on it. The "not interested" button on a post was doing that.
 */
class IconsTest extends TestCase
{
    public function test_every_icon_a_view_asks_for_exists(): void
    {
        $unknown = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/<x-icon\s+name="([^"{}]+)"/', $file->getContents(), $matches);

            foreach ($matches[1] as $name) {
                if (trim(Icons::path($name)) === '') {
                    $unknown[] = $name.' in '.$file->getRelativePathname();
                }
            }
        }

        $this->assertSame([], $unknown, 'Icons that draw nothing: '.implode(', ', $unknown));
    }

    public function test_the_not_interested_button_draws_an_eye_with_a_line_through_it(): void
    {
        $this->assertNotSame('', trim(Icons::path('eye-off')));
    }
}
