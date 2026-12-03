<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Every channel is private and scoped to the signed-in user, so a browser can
 * only listen to its own conversations and its own notifications.
 */
Broadcast::channel('chat.{userId}', fn (User $user, int $userId) => $user->id === $userId);
Broadcast::channel('user.{userId}', fn (User $user, int $userId) => $user->id === $userId);
