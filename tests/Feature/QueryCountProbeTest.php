<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QueryCountProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe(): void
    {
        $me = User::factory()->create(['username' => 'probe_me']);
        $author = User::factory()->create(['username' => 'probe_author']);
        $me->following()->attach($author->id);

        for ($i = 0; $i < 10; $i++) {
            $post = Post::create(['user_id' => $author->id, 'body' => 'بوست رقم '.$i]);
            for ($j = 0; $j < 3; $j++) {
                $commenter = User::factory()->create();
                Comment::create(['post_id' => $post->id, 'user_id' => $commenter->id, 'body' => 'تعليق']);
            }
        }

        foreach (['/@probe_author', '/'] as $path) {
            $count = 0;
            $seen = [];
            DB::listen(function ($q) use (&$count, &$seen) {
                $count++;
                $key = preg_replace('/\s+/', ' ', substr($q->sql, 0, 110));
                $seen[$key] = ($seen[$key] ?? 0) + 1;
            });
            $this->actingAs($me)->get($path)->assertOk();
            arsort($seen);
            fwrite(STDERR, "\n== ".$path.' => '.$count." queries\n");
            foreach (array_slice($seen, 0, 8, true) as $sql => $n) {
                fwrite(STDERR, '   '.$n.'x '.$sql."\n");
            }
        }
        $this->assertTrue(true);
    }
}
