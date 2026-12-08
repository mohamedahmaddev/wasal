<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The one long-lived Google credential that lets the server send push. */
class PushCredential extends Model
{
    protected $fillable = ['refresh_token', 'service_account', 'client_id', 'client_secret'];

    protected $casts = [
        'refresh_token' => 'encrypted',
        'service_account' => 'encrypted',
        'client_secret' => 'encrypted',
    ];

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }

    /** The row writes itself, so the admin page never has to pick an id. */
    public static function remember(array $values): self
    {
        $row = static::current() ?? new self;
        $row->fill($values)->save();

        return $row;
    }

    public static function serviceAccount(): ?string
    {
        try {
            $raw = static::current()?->service_account;
        } catch (\Throwable) {
            return null;
        }

        return is_string($raw) && trim($raw) !== '' ? $raw : null;
    }

    public static function clientId(): string
    {
        try {
            $stored = (string) (static::current()?->client_id ?? '');
        } catch (\Throwable) {
            $stored = '';
        }

        return $stored !== '' ? $stored : (string) config('services.firebase.client_id');
    }

    /** Where Google sends the browser back: the env value, else this request's host. */
    public static function redirectUri(): string
    {
        $set = (string) config('services.firebase.redirect_uri');

        return $set !== '' ? $set : route('oauth.google.callback');
    }

    public static function clientSecret(): string
    {
        try {
            $stored = (string) (static::current()?->client_secret ?? '');
        } catch (\Throwable) {
            $stored = '';
        }

        return $stored !== '' ? $stored : (string) config('services.firebase.client_secret');
    }
}
