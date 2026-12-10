<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Someone asked to follow a private account and is waiting for the answer. */
class FollowRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(public User $requester, public User $owner) {}
}
