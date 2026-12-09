<?php

namespace App\Events;

use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Someone put an emoji on a story, so its owner can hear about it. */
class StoryReacted
{
    use Dispatchable, SerializesModels;

    public function __construct(public Story $story, public User $actor, public string $emoji) {}
}
