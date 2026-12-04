<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreviewDumpTest extends TestCase
{
    use RefreshDatabase;

    public function test_dump_pages(): void
    {
        $this->seed();
        $me = User::where('username', 'mohamed')->first() ?? User::first();
        $other = User::where('id', '!=', $me->id)->orderBy('id')->first();
        $post = Post::orderByDesc('id')->first();

        $pages = [
            'feed' => '/',
            'explore' => '/explore',
            'chats' => '/chat',
            'conversation' => '/chat/@'.$other->username,
            'alerts' => '/notifications',
            'profile' => '/@'.$me->username,
            'post' => '/posts/'.$post->id,
        ];

        foreach ($pages as $name => $path) {
            $res = $this->actingAs($me)->get($path);
            file_put_contents('/downloads/laravel-social/app/public/preview/'.$name.'.html', $res->getContent());
            fwrite(STDERR, $name.' -> '.$res->getStatusCode().' '.strlen($res->getContent())."\n");
        }
        $this->assertTrue(true);
    }
}
