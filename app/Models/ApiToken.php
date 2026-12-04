<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A bearer token for the mobile app. The plain token is shown once; only its hash is kept. */
class ApiToken extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: self, 1: string} the record and the plain token */
    public static function issue(User $user, string $name = 'mobile', int $days = 90): array
    {
        $plain = 'wsl_'.Str::random(48);
        $row = static::create([
            'user_id' => $user->id,
            'name' => mb_substr($name, 0, 80) ?: 'mobile',
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays($days),
        ]);

        return [$row, $plain];
    }

    public static function findPlain(string $plain): ?self
    {
        return static::where('token_hash', hash('sha256', $plain))->where('expires_at', '>', now())->first();
    }
}
