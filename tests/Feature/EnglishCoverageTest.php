<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The English toggle is only real if the screens people open are translated.
 * This walks the views and the services behind them and fails on any string
 * that has no English.
 */
class EnglishCoverageTest extends TestCase
{
    public function test_the_covered_screens_are_fully_translated(): void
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
            'resources/views/partials/message.blade.php',
            'resources/views/partials/messages.blade.php',
            'app/Services/FirstStepsService.php',
            'app/Listeners/SendSocialNotification.php',
        ];

        foreach (['chat', 'profile', 'settings', 'groups', 'pages', 'people', 'auth', 'search', 'posts', 'stories', 'calls', 'saved', 'hashtags', 'admin', 'pages_', 'onboarding', 'app', 'partials', 'events'] as $folder) {
            foreach (glob(base_path('resources/views/'.$folder.'/*.blade.php')) ?: [] as $file) {
                $views[] = 'resources/views/'.$folder.'/'.basename($file);
            }
        }

        foreach (['app/Http/Controllers', 'app/Services', 'app/Listeners', 'app/Support', 'app/Models', 'app/Http/Requests'] as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder)));
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $views[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        $english = json_decode((string) file_get_contents(lang_path('en.json')), true);
        $this->assertIsArray($english);

        $missing = [];

        foreach (array_unique($views) as $view) {
            $path = base_path($view);
            $this->assertFileExists($path);

            $source = (string) file_get_contents($path);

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
