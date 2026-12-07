<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who forgot their password and asked for help. The site has no mailer
 * on the free plan, so these land here and the admin hands out a new password.
 */
class PasswordResetRequest extends Model
{
    protected $fillable = ['user_id', 'identifier', 'ip', 'handled_at'];

    protected $casts = ['handled_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The one still waiting, if this account asked more than once. */
    public static function open(): \Illuminate\Database\Eloquent\Collection
    {
        return static::with('user')->whereNull('handled_at')->latest()->get();
    }
}
