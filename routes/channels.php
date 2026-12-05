<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Every channel is private and scoped to the signed-in user, so a browser can
 * only listen to its own conversations and its own notifications.
 */
Broadcast::channel('chat.{userId}', fn (User $user, int $userId) => $user->id === $userId);
Broadcast::channel('user.{userId}', fn (User $user, int $userId) => $user->id === $userId);

// One channel per pair of people, so a typing whisper only reaches the two
// sides of the conversation.
Broadcast::channel('conversation.{a}.{b}', function (User $user, int $a, int $b) {
    return $user->id === $a || $user->id === $b;
});

// A call's signalling channel belongs to one person: only they hear the ring,
// the answer and the ICE candidates for calls they are part of.
Broadcast::channel('call.{userId}', fn (User $user, int $userId) => $user->id === $userId);
