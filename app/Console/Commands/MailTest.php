<?php

namespace App\Console\Commands;

use App\Mail\WasalTestMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Proves the mail settings actually reach an inbox.
 *
 * On the free host there is no shell, so this is run from the dashboard's shell
 * tab: `php artisan mail:test you@example.com`. It reports the mailer, host and
 * port it used, then whether the send threw.
 */
class MailTest extends Command
{
    protected $signature = 'mail:test {to : Where the test message goes}';

    protected $description = 'Send a test email with the configured mailer';

    public function handle(): int
    {
        $to = (string) $this->argument('to');

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('اكتب إيميل صحيح.');

            return self::FAILURE;
        }

        $this->line('mailer: '.config('mail.default'));
        $this->line('host: '.config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port'));
        $this->line('from: '.config('mail.from.address'));

        try {
            Mail::to($to)->send(new WasalTestMail());
        } catch (\Throwable $e) {
            $this->error('فشل الإرسال: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('اتبعتت لـ '.$to);

        return self::SUCCESS;
    }
}
