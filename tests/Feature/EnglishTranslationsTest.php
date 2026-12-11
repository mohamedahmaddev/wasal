<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The site has an English switch, so every Arabic sentence written through
 * __() needs its English line in lang/en.json. One that is missing is not an
 * error: the reader just gets Arabic in the middle of an English page.
 */
class EnglishTranslationsTest extends TestCase
{
    public function test_every_arabic_sentence_has_an_english_line(): void
    {
        $english = json_decode((string) File::get(base_path('lang/en.json')), true);
        $this->assertIsArray($english);

        $missing = [];
        $seen = 0;

        foreach (array_merge(File::allFiles(app_path()), File::allFiles(resource_path('views'))) as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            $source = (string) File::get($file->getPathname());

            preg_match_all("/__\\(\\s*'((?:[^'\\\\\\\\]|\\\\\\\\.)+)'/u", $source, $m);

            foreach ($m[1] as $key) {
                if (preg_match('/[\x{0600}-\x{06FF}]/u', $key) !== 1) {
                    continue;
                }

                $seen++;

                if (array_key_exists($key, $english)) {
                    continue;
                }

                $missing[$key] = $file->getRelativePathname();
            }
        }

        // If the scan itself broke, the check below would pass on nothing.
        $this->assertGreaterThan(300, $seen, 'the scan found almost no Arabic sentences');
        $this->assertSame([], $missing, 'Arabic sentences with no English line: '.json_encode($missing, JSON_UNESCAPED_UNICODE));
    }
}
