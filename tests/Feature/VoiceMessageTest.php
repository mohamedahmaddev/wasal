<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class VoiceMessageTest extends TestCase
{
    use RefreshDatabase;

    private function pair(): array
    {
        return [User::factory()->create(), User::factory()->create()];
    }

    public function test_a_webm_voice_note_is_accepted(): void
    {
        [$me, $other] = $this->pair();

        $this->actingAs($me)->postJson("/chat/@{$other->username}", [
            'kind' => 'voice',
            'audio' => UploadedFile::fake()->create('voice.webm', 40, 'audio/webm'),
        ])->assertOk();

        $this->assertSame(1, Message::where('sender_id', $me->id)->whereNotNull('audio')->count());
    }

    public function test_an_mp4_voice_note_from_ios_is_accepted(): void
    {
        [$me, $other] = $this->pair();

        $this->actingAs($me)->postJson("/chat/@{$other->username}", [
            'kind' => 'voice',
            'audio' => UploadedFile::fake()->create('voice.m4a', 40, 'audio/mp4'),
        ])->assertOk();
    }

    public function test_an_ogg_voice_note_is_accepted(): void
    {
        [$me, $other] = $this->pair();

        $this->actingAs($me)->postJson("/chat/@{$other->username}", [
            'kind' => 'voice',
            'audio' => UploadedFile::fake()->create('voice.ogg', 40, 'audio/ogg'),
        ])->assertOk();
    }

    public function test_a_voice_kind_without_a_file_is_refused(): void
    {
        [$me, $other] = $this->pair();

        $this->actingAs($me)->postJson("/chat/@{$other->username}", ['kind' => 'voice'])
            ->assertStatus(422);
    }

    public function test_a_random_binary_is_refused(): void
    {
        [$me, $other] = $this->pair();

        $this->actingAs($me)->postJson("/chat/@{$other->username}", [
            'kind' => 'voice',
            'audio' => UploadedFile::fake()->create('voice.webm', 10, 'application/zip'),
        ])->assertStatus(422);
    }
}
