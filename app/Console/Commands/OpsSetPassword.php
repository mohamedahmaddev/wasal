<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * One-off: set an account's password from a hash the deploy carries.
 *
 * The host has no shell for us to run this by hand, and its mailer only logs,
 * so a forgotten password cannot be reset through the site. The schedule calls
 * this every minute; it does nothing unless database/ops/admin-password.hash
 * exists, and it deletes the hash the moment it is used, so it can never run
 * twice.
 */
class OpsSetPassword extends Command
{
    protected $signature = 'wasal:ops-set-password {username=mohamed}';

    protected $description = 'Set one account password from database/ops/admin-password.hash, once';

    public function handle(): int
    {
        $path = database_path('ops/admin-password.hash');

        if (! is_file($path)) {
            return self::SUCCESS;
        }

        $hash = trim((string) file_get_contents($path));

        if ($hash === '') {
            @unlink($path);

            return self::SUCCESS;
        }

        $user = User::where('username', $this->argument('username'))->first();

        if ($user === null) {
            $this->error('No such account: '.$this->argument('username'));

            return self::FAILURE;
        }

        $user->forceFill(['password' => $hash])->save();
        @unlink($path);

        $this->info('Password set for '.$user->username.'; hash removed.');

        return self::SUCCESS;
    }
}
