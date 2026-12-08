<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A word that keeps a post out of one person's feed. */
#[Fillable(['user_id', 'word'])]
class MutedWord extends Model
{
    public const MAX_WORDS = 50;

    public const MAX_LENGTH = 40;

    /**
     * Letters, numbers, spaces and the marks people actually type: @ for a
     * mention, # for a tag, . and - for a name. Anything else is refused,
     * because % and _ would turn the word into a pattern.
     */
    public const PATTERN = '/^[\p{L}\p{N} @#.\-]+$/u';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Stored folded, so the match does not care how a word was typed. */
    public static function fold(string $word): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $word) ?? $word));
    }

    /** @return array<int, string> */
    public static function rule(): array
    {
        return ['required', 'string', 'max:'.self::MAX_LENGTH, 'regex:'.self::PATTERN];
    }
}
