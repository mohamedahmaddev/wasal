<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The English toggle is only real if the screens people open first are
 * translated. This walks the views and fails on any string with no English.
 */
class EnglishCoverageTest extends TestCase
{
    public function test_the_first_screens_are_fully_translated(): void
    {
        $views = [
            'resources/views/layouts/app.blade.php',
            'resources/views/feed/index.blade.php',
            'resources/views/notifications/index.blade.php',
            'resources/views/partials/post.blade.php',
            'resources/views/partials/comment.blade.php',
            'resources/views/partials/first-steps.blade.php',
            'resources/views/partials/stories.blade.php',
            'resources/views/partials/flash.blade.php',
            'resources/views/chat/index.blade.php',
            'resources/views/chat/show.blade.php',
            'resources/views/partials/message.blade.php',
            'resources/views/partials/messages.blade.php',
            'app/Services/FirstStepsService.php',
            'app/Listeners/SendSocialNotification.php',
        ];

        $english = json_decode((string) file_get_contents(lang_path('en.json')), true);
        $this->assertIsArray($english);

        $missing = [];

        foreach ($views as $view) {
            $source = (string) file_get_contents(base_path($view));

            preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $source, $found);

            foreach ($found[1] as $key) {
                if (! array_key_exists($key, $english)) {
                    $missing[] = $key;
                }
            }
        }

        $missing = array_values(array_unique($missing));

        $this->assertSame([], $missing, 'No English for: '.implode(' | ', $missing));
    }
}
