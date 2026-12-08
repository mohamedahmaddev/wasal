<?php

namespace Tests\Feature;

use App\Support\BuildCommit;
use Tests\TestCase;

class VersionPageTest extends TestCase
{
    public function test_version_reports_the_configured_commit(): void
    {
        config(['app.commit' => 'abc1234']);

        $this->getJson('/version')
            ->assertOk()
            ->assertJsonPath('commit', 'abc1234');
    }

    public function test_version_is_never_cached(): void
    {
        $response = $this->getJson('/version')->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_an_empty_configured_commit_falls_back_to_the_checkout(): void
    {
        config(['app.commit' => '']);

        $commit = (string) $this->getJson('/version')->assertOk()->json('commit');

        // A deployed checkout gives a short sha; a tarball with no .git gives ''.
        $this->assertMatchesRegularExpression('/^([0-9a-f]{7})?$/', $commit);
    }

    public function test_it_reads_a_loose_ref(): void
    {
        $dir = $this->gitFixture();
        file_put_contents($dir.'/.git/refs/heads/main', str_repeat('b', 40)."\n");

        $this->assertSame(substr(str_repeat('b', 40), 0, 7), BuildCommit::fromGit($dir));
    }

    public function test_it_reads_a_packed_ref(): void
    {
        $dir = $this->gitFixture();
        file_put_contents(
            $dir.'/.git/packed-refs',
            "# pack-refs with: peeled fully-peeled sorted\n".str_repeat('c', 40)." refs/heads/main\n",
        );

        $this->assertSame(substr(str_repeat('c', 40), 0, 7), BuildCommit::fromGit($dir));
    }

    public function test_it_reads_a_detached_head(): void
    {
        $dir = $this->gitFixture();
        file_put_contents($dir.'/.git/HEAD', str_repeat('d', 40)."\n");

        $this->assertSame(substr(str_repeat('d', 40), 0, 7), BuildCommit::fromGit($dir));
    }

    public function test_a_checkout_without_git_says_nothing(): void
    {
        $dir = sys_get_temp_dir().'/wasal-nogit-'.uniqid();
        mkdir($dir, 0777, true);

        $this->assertSame('', BuildCommit::fromGit($dir));
    }

    /** A throwaway directory holding a .git whose HEAD points at refs/heads/main. */
    private function gitFixture(): string
    {
        $dir = sys_get_temp_dir().'/wasal-git-'.uniqid();
        mkdir($dir.'/.git/refs/heads', 0777, true);
        file_put_contents($dir.'/.git/HEAD', "ref: refs/heads/main\n");

        return $dir;
    }
}
