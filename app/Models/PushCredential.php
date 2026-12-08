<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The one long-lived Google credential that lets the server send push. */
class PushCredential extends Model
{
    protected $fillable = ['refresh_token'];

    protected $casts = ['refresh_token' => 'encrypted'];

    public static function current(): ?self
    {
        return static::query()->latest('id')->first();
    }
}
