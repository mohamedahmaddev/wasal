<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A plain message used by `php artisan mail:test` to prove SMTP works. */
class WasalTestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'وصال: تجربة الإيميل');
    }

    public function content(): Content
    {
        return new Content(text: 'text/mail-test');
    }
}
