<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The post a person started and has not sent yet. One per person. */
#[Fillable(['user_id', 'body'])]
class PostDraft extends Model
{
    public const MAX_LENGTH = 2000;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
