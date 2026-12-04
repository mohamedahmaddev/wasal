<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailTestCommandTest extends TestCase
{
    public function test_the_mail_test_command_sends_a_message(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['to' => 'someone@example.com'])->assertSuccessful();

        Mail::assertSent(\App\Mail\WasalTestMail::class);
    }

    public function test_a_bad_address_is_refused(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['to' => 'not-an-email'])->assertFailed();

        Mail::assertNothingSent();
    }
}
