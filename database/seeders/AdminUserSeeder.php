<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Recreates the owner account after a database reset.
 *
 * The password never lives in the repo: it comes from ADMIN_PASSWORD (a Render
 * secret). Without that variable an existing admin keeps its password and a new
 * one is created with a random password nobody knows.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) env('ADMIN_EMAIL', 'mohamed.ahmad.dev@gmail.com');
        $username = (string) env('ADMIN_USERNAME', 'mohamed');
        $name = (string) env('ADMIN_NAME', 'Mohamed Ahmad');
        $password = (string) env('ADMIN_PASSWORD', '');

        // Match on either identifier: an older database may hold the account with a
        // different email but the same username.
        $admin = User::where('email', $email)->orWhere('username', $username)->first();

        if (! $admin) {
            $admin = new User([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => Hash::make($password !== '' ? $password : Str::random(40)),
            ]);
        }

        $admin->name = $name;
        $admin->username = $username;
        $admin->email = $email;
        $admin->is_admin = true;

        // Only re-hash when the stored password no longer matches the secret, so
        // restarting the container does not invalidate the hash on every boot.
        if ($password !== '' && ! ($admin->exists && Hash::check($password, $admin->password))) {
            $admin->password = Hash::make($password);
        }

        $admin->email_verified_at ??= now();
        $admin->save();

        if ($password === '') {
            $this->command?->warn('ADMIN_PASSWORD is not set: the admin account was created without a usable password.');
        }
    }
}
