<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** The owner of a private account let the asker in. */
class FollowRequestAccepted
{
    use Dispatchable, SerializesModels;

    public function __construct(public User $owner, public User $requester) {}
}
