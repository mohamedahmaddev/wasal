<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Someone put an emoji reaction on a post or a comment for the first time. */
class ReactionGiven
{
    use Dispatchable, SerializesModels;

    public function __construct(public Model $target, public User $actor, public string $emoji) {}
}
