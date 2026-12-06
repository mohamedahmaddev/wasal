<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\PostDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostDraftTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        [, $plain] = ApiToken::issue($u);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_the_app_saves_reads_and_clears_one_draft(): void
    {
        $me = User::factory()->create();
        $h = $this->headers($me);

        $this->withHeaders($h)->getJson('/api/v1/drafts/post')->assertOk()->assertJsonPath('draft', null);
        $this->withHeaders($h)->putJson('/api/v1/drafts/post', ['body' => 'أول مسودة'])->assertOk();
        $this->withHeaders($h)->putJson('/api/v1/drafts/post', ['body' => 'تعديل'])->assertOk();

        $this->assertSame(1, PostDraft::count());
        $this->withHeaders($h)->getJson('/api/v1/drafts/post')->assertJsonPath('draft.body', 'تعديل');

        $this->withHeaders($h)->putJson('/api/v1/drafts/post', ['body' => '   '])->assertOk();
        $this->assertSame(0, PostDraft::count());
    }

    public function test_the_website_shares_the_same_draft(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->putJson(route('draft.save'), ['body' => 'من الويب'])->assertOk();
        $this->withHeaders($this->headers($me))->getJson('/api/v1/drafts/post')->assertJsonPath('draft.body', 'من الويب');
        $this->actingAs($me)->deleteJson(route('draft.destroy'))->assertOk();
        $this->assertSame(0, PostDraft::count());
    }

    public function test_drafts_are_private_and_length_limited(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        PostDraft::create(['user_id' => $a->id, 'body' => 'سري']);

        $this->withHeaders($this->headers($b))->getJson('/api/v1/drafts/post')->assertJsonPath('draft', null);
        $this->withHeaders($this->headers($b))->putJson('/api/v1/drafts/post', ['body' => str_repeat('x', 2001)])->assertStatus(422);
    }

    public function test_a_stranger_cannot_read_drafts(): void
    {
        $this->getJson('/api/v1/drafts/post')->assertUnauthorized();
    }

    public function test_publishing_clears_the_draft_on_web_and_app(): void
    {
        $me = User::factory()->create();
        PostDraft::create(['user_id' => $me->id, 'body' => 'نص']);

        $this->withHeaders($this->headers($me))->postJson('/api/v1/posts', ['body' => 'نص'])->assertCreated();
        $this->assertSame(0, PostDraft::count());

        PostDraft::create(['user_id' => $me->id, 'body' => 'نص تاني']);
        $this->flushHeaders();
        $this->actingAs($me)->post(route('posts.store'), ['body' => 'نص تاني'])->assertRedirect();
        $this->assertSame(0, PostDraft::count());
    }
}
