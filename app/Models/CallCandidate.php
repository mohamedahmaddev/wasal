<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One ICE candidate, kept briefly so a client that missed the socket can still catch up. */
#[Fillable(['call_id', 'from_user_id', 'candidate'])]
class CallCandidate extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['candidate' => 'array', 'created_at' => 'datetime'];
    }
}
