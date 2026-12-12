<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CallController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\DraftController;
use App\Http\Controllers\Api\V1\HighlightController;
use App\Http\Controllers\Api\V1\InboxController;
use App\Http\Controllers\Api\V1\MutedWordsController;
use App\Http\Controllers\Api\V1\PageController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\StoryController;
use Illuminate\Support\Facades\Route;

/*
 * Read-only JSON API. It uses the session guard rather than Sanctum tokens, so it
 * is only reachable from a signed-in browser session on the same origin.
 */
Route::middleware(['web', 'auth'])->group(function () {
    // Same action as the /api/v1 twin, so a rule lives in one place only.
    Route::get('posts', [ContentController::class, 'feed'])->name('api.posts.index');
    Route::get('posts/{post}', [ContentController::class, 'show'])->whereNumber('post')->name('api.posts.show');
    Route::get('users/{user:username}', [ContentController::class, 'profile'])->name('api.users.show');
    Route::get('users/{user:username}/posts', [ContentController::class, 'profilePosts'])->name('api.users.posts');
});

/*
 * Mobile API v1 (bearer tokens). Same rules as the website: blocks, privacy and policies all apply.
 */
Route::prefix('v1')->group(function () {
    Route::get('auth/challenge', [AuthController::class, 'challenge'])->middleware('throttle:30,1');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('auth/password-request', [AuthController::class, 'passwordRequest'])->middleware('throttle:5,1');

    // The second step: trade the challenge from a 2FA login plus a code for a token.
    Route::post('auth/two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1');

    Route::middleware(['api.token', 'throttle:120,1'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('devices', [\App\Http\Controllers\Api\V1\DeviceController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('devices', [\App\Http\Controllers\Api\V1\DeviceController::class, 'destroy'])->middleware('throttle:30,1');
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/logout-all', [AuthController::class, 'logoutEverywhere']);

        Route::get('feed', [ContentController::class, 'feed']);
        Route::get('explore', [ContentController::class, 'explore']);
        Route::post('posts', [ContentController::class, 'store'])->middleware('throttle:20,1');
        Route::get('posts/{post}', [ContentController::class, 'show'])->whereNumber('post');
        Route::post('posts/{post}/like', [ContentController::class, 'like'])->whereNumber('post');
        Route::get('posts/{post}/likes', [ContentController::class, 'likers'])->whereNumber('post');
        Route::post('posts/{post}/pin', [ContentController::class, 'pinPost'])->whereNumber('post')->middleware('throttle:20,1');
        Route::post('posts/{post}/save', [ContentController::class, 'toggleSave'])->whereNumber('post');
        Route::post('posts/{post}/poll/vote', [ContentController::class, 'votePoll'])->whereNumber('post')->middleware('throttle:60,1');
        Route::get('saved', [ContentController::class, 'saved']);
        Route::get('pages', [PageController::class, 'index']);
        Route::post('pages', [PageController::class, 'store'])->middleware('throttle:20,1');
        Route::get('pages/{slug}', [PageController::class, 'show']);
        Route::post('pages/{slug}/follow', [PageController::class, 'follow'])->middleware('throttle:60,1');
        Route::post('pages/{slug}/posts', [PageController::class, 'storePost'])->middleware('throttle:20,1');
        Route::put('pages/{slug}', [PageController::class, 'update'])->middleware('throttle:20,1');
        Route::post('pages/{slug}/cover', [PageController::class, 'cover'])->middleware('throttle:20,1');
        Route::delete('pages/{slug}', [PageController::class, 'destroy'])->middleware('throttle:20,1');
        Route::get('search', [ContentController::class, 'search']);
        Route::post('me/update', [ContentController::class, 'updateMe'])->middleware('throttle:20,1');
        Route::delete('me', [AuthController::class, 'destroyAccount'])->middleware('throttle:5,1');
        Route::get('me/export', [AuthController::class, 'exportData'])->middleware('throttle:3,1');
        Route::get('me/first-steps', [ContentController::class, 'firstSteps']);
        Route::get('me/mentions', [ContentController::class, 'mentionInbox'])->middleware('throttle:60,1');
        Route::get('me/notification-prefs', [ContentController::class, 'notificationPrefs']);
        Route::put('me/notification-prefs', [ContentController::class, 'setNotificationPrefs'])->middleware('throttle:30,1');
        Route::put('me/first-steps/hidden', [ContentController::class, 'setFirstStepsHidden'])->middleware('throttle:20,1');
        Route::put('posts/{post}', [ContentController::class, 'update'])->whereNumber('post')->middleware('throttle:20,1');
        Route::get('posts/{post}/revisions', [ContentController::class, 'revisions'])->whereNumber('post')->middleware('throttle:60,1');
        Route::post('posts/{post}/react', [ContentController::class, 'react'])->whereNumber('post')->middleware('throttle:120,1');
        Route::post('posts/{post}/hide', [ContentController::class, 'hide'])->whereNumber('post')->middleware('throttle:60,1');
        Route::post('posts/{post}/report', [ContentController::class, 'report'])->whereNumber('post')->middleware('throttle:20,1');
        Route::post('comments/{comment}/report', [ContentController::class, 'reportComment'])->whereNumber('comment')->middleware('throttle:20,1');
        Route::post('comments/{comment}/pin', [ContentController::class, 'pinComment'])->whereNumber('comment')->middleware('throttle:30,1');
        Route::post('users/{user:username}/report', [ContentController::class, 'reportUser'])->middleware('throttle:20,1');
        Route::get('mentions', [ContentController::class, 'mentions'])->middleware('throttle:120,1');
        Route::post('posts/{post}/comments/{comment}/react', [ContentController::class, 'reactComment'])->whereNumber('post')->whereNumber('comment')->middleware('throttle:120,1');
        Route::put('posts/{post}/comments/{comment}', [ContentController::class, 'updateComment'])->whereNumber('post')->whereNumber('comment')->middleware('throttle:30,1');
        Route::get('posts/{post}/comments', [ContentController::class, 'comments'])->whereNumber('post');
        Route::post('posts/{post}/comments', [ContentController::class, 'storeComment'])->whereNumber('post')->middleware('throttle:30,1');
        Route::delete('posts/{post}', [ContentController::class, 'destroy'])->whereNumber('post');
        Route::delete('posts/{post}/comments/{comment}', [ContentController::class, 'destroyComment'])->whereNumber('post')->whereNumber('comment');
        Route::get('users/suggested', [\App\Http\Controllers\Api\UserController::class, 'suggested'])->middleware('throttle:60,1');
        Route::get('people', [\App\Http\Controllers\Api\UserController::class, 'directory'])->middleware('throttle:60,1');
        Route::get('visitors', [\App\Http\Controllers\Api\UserController::class, 'visitors'])->middleware('throttle:60,1');
        Route::get('events', [\App\Http\Controllers\Api\V1\EventController::class, 'index'])->middleware('throttle:60,1');
        Route::get('events/{event}', [\App\Http\Controllers\Api\V1\EventController::class, 'show'])->whereNumber('event')->middleware('throttle:60,1');
        Route::post('events/{event}/join', [\App\Http\Controllers\Api\V1\EventController::class, 'join'])->whereNumber('event')->middleware('throttle:60,1');
        Route::post('events/{event}/leave', [\App\Http\Controllers\Api\V1\EventController::class, 'leave'])->whereNumber('event')->middleware('throttle:60,1');
        Route::post('events/{event}/invite', [\App\Http\Controllers\Api\V1\EventController::class, 'invite'])->whereNumber('event')->middleware('throttle:20,1');
        Route::get('events/{event}/comments', [\App\Http\Controllers\Api\V1\EventController::class, 'comments'])->whereNumber('event')->middleware('throttle:60,1');
        Route::post('events/{event}/comments', [\App\Http\Controllers\Api\V1\EventController::class, 'comment'])->whereNumber('event')->middleware('throttle:30,1');
        Route::delete('events/{event}/comments/{comment}', [\App\Http\Controllers\Api\V1\EventController::class, 'deleteComment'])->whereNumber('event')->whereNumber('comment')->middleware('throttle:30,1');
        Route::post('events', [\App\Http\Controllers\Api\V1\EventController::class, 'store'])->middleware('throttle:20,1');
        Route::put('events/{event}', [\App\Http\Controllers\Api\V1\EventController::class, 'update'])->whereNumber('event')->middleware('throttle:20,1');
        Route::delete('events/{event}', [\App\Http\Controllers\Api\V1\EventController::class, 'destroy'])->whereNumber('event')->middleware('throttle:20,1');
        Route::post('events/{event}/cover', [\App\Http\Controllers\Api\V1\EventController::class, 'cover'])->whereNumber('event')->middleware('throttle:20,1');
        Route::get('users/{user:username}', [ContentController::class, 'profile']);
        Route::get('users/{user:username}/posts', [ContentController::class, 'profilePosts']);
        Route::get('users/{user:username}/events', [ContentController::class, 'profileEvents'])->middleware('throttle:60,1');
        Route::post('users/{user:username}/follow', [ContentController::class, 'follow']);
        Route::get('follow-requests', [ContentController::class, 'followRequests']);
        Route::post('follow-requests/{user:username}/accept', [ContentController::class, 'acceptFollowRequest'])->middleware('throttle:60,1');
        Route::post('follow-requests/{user:username}/reject', [ContentController::class, 'rejectFollowRequest'])->middleware('throttle:60,1');
        Route::get('users/{user:username}/followers', [ContentController::class, 'followers']);
        Route::get('users/{user:username}/following', [ContentController::class, 'following']);

        Route::get('drafts/post', [DraftController::class, 'show'])->middleware('throttle:60,1');
        Route::put('drafts/post', [DraftController::class, 'save'])->middleware('throttle:60,1');
        Route::delete('drafts/post', [DraftController::class, 'destroy'])->middleware('throttle:60,1');
        Route::get('muted-words', [MutedWordsController::class, 'index'])->middleware('throttle:60,1');
        Route::post('muted-words', [MutedWordsController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('muted-words/{word}', [MutedWordsController::class, 'destroy'])->middleware('throttle:30,1');
        Route::get('posts/archive', [ContentController::class, 'archiveList'])->middleware('throttle:60,1');
        Route::post('posts/{post}/archive', [ContentController::class, 'archive'])->whereNumber('post')->middleware('throttle:30,1');
        Route::post('posts/{post}/repost', [ContentController::class, 'repost'])->whereNumber('post')->middleware('throttle:30,1');
        Route::get('posts/{post}/reposters', [ContentController::class, 'reposters'])->whereNumber('post')->middleware('throttle:60,1');

        Route::get('stories', [StoryController::class, 'index']);
        Route::get('users/{user:username}/stories', [StoryController::class, 'byUser']);
        Route::get('me/stories/archive', [StoryController::class, 'archive']);
        Route::get('users/{user:username}/highlights', [HighlightController::class, 'byUser']);
        Route::post('highlights', [HighlightController::class, 'store']);
        Route::get('highlights/{highlight}', [HighlightController::class, 'show']);
        Route::put('highlights/{highlight}/cover', [HighlightController::class, 'cover']);
        Route::delete('highlights/{highlight}', [HighlightController::class, 'destroy']);
        Route::post('stories', [StoryController::class, 'store'])->middleware('throttle:20,1');
        Route::post('stories/{story}/view', [StoryController::class, 'view'])->whereNumber('story')->middleware('throttle:120,1');
        Route::get('stories/{story}/viewers', [StoryController::class, 'viewers'])->whereNumber('story');
        Route::post('stories/{story}/reply', [StoryController::class, 'reply'])->whereNumber('story')->middleware('throttle:30,1');
        Route::post('stories/{story}/react', [StoryController::class, 'react'])->whereNumber('story')->middleware('throttle:60,1');
        Route::delete('stories/{story}', [StoryController::class, 'destroy'])->whereNumber('story');

        Route::get('calls/ice', [CallController::class, 'iceServers']);
        Route::get('calls', [CallController::class, 'index'])->middleware('throttle:60,1');
        Route::get('calls/pending', [CallController::class, 'pending'])->middleware('throttle:60,1');
        Route::post('calls/seen', [CallController::class, 'seen'])->middleware('throttle:60,1');
        Route::post('calls', [CallController::class, 'start'])->middleware('throttle:30,1');
        Route::get('calls/{call}', [CallController::class, 'show'])->whereNumber('call');
        Route::post('calls/{call}/answer', [CallController::class, 'answer'])->whereNumber('call')->middleware('throttle:60,1');
        Route::post('calls/{call}/decline', [CallController::class, 'decline'])->whereNumber('call')->middleware('throttle:60,1');
        Route::get('calls/{call}/ice', [CallController::class, 'candidates'])->whereNumber('call')->middleware('throttle:240,1');
        Route::post('calls/{call}/ice', [CallController::class, 'ice'])->whereNumber('call')->middleware('throttle:240,1');
        Route::post('calls/{call}/end', [CallController::class, 'end'])->whereNumber('call')->middleware('throttle:60,1');

        Route::get('me/blocked', [SettingsController::class, 'blocked'])->middleware('throttle:60,1');
        Route::get('settings', [SettingsController::class, 'show']);
        Route::post('settings', [SettingsController::class, 'update'])->middleware('throttle:30,1');
        Route::post('onboarding/complete', [SettingsController::class, 'completeOnboarding'])->middleware('throttle:20,1');
        Route::post('settings/password', [SettingsController::class, 'updatePassword'])->middleware('throttle:5,1');

        Route::post('settings/two-factor', [SettingsController::class, 'enableTwoFactor'])->middleware('throttle:10,1');
        Route::post('settings/two-factor/confirm', [SettingsController::class, 'confirmTwoFactor'])->middleware('throttle:10,1');
        Route::delete('settings/two-factor', [SettingsController::class, 'disableTwoFactor'])->middleware('throttle:10,1');
        Route::post('settings/two-factor/recovery-codes', [SettingsController::class, 'regenerateRecoveryCodes'])->middleware('throttle:10,1');
        Route::get('me/muted', [SettingsController::class, 'muted'])->middleware('throttle:60,1');
        Route::post('settings/mute/{user:username}', [SettingsController::class, 'toggleMute'])->middleware('throttle:60,1');
        Route::post('settings/close/{user:username}', [SettingsController::class, 'toggleClose'])->middleware('throttle:60,1');
        Route::post('settings/hidden/{user:username}', [SettingsController::class, 'toggleHidden'])->middleware('throttle:60,1');
        Route::post('users/{user:username}/block', [SettingsController::class, 'toggleBlock'])->middleware('throttle:30,1');

        Route::get('hashtags', [ContentController::class, 'hashtags'])->middleware('throttle:60,1');
        Route::get('hashtags/{name}', [ContentController::class, 'hashtag'])->middleware('throttle:60,1');
        Route::post('hashtags/{name}/follow', [ContentController::class, 'followHashtag'])->middleware('throttle:60,1');
        Route::get('counts', [InboxController::class, 'counts']);
        Route::get('notifications', [InboxController::class, 'notifications']);
        Route::post('notifications/read', [InboxController::class, 'readAllNotifications']);
        Route::get('chats', [InboxController::class, 'conversations']);
        // One search across every conversation: the app's inbox search.
        Route::get('chats/search', [InboxController::class, 'searchAll'])->middleware('throttle:60,1');
        Route::get('chats/{user:username}/mute', [\App\Http\Controllers\ChatMuteController::class, 'state']);
        Route::put('chats/{user:username}/mute', [\App\Http\Controllers\ChatMuteController::class, 'mute']);
        Route::delete('chats/{user:username}/mute', [\App\Http\Controllers\ChatMuteController::class, 'unmute']);
        Route::get('chats/{user:username}/pin', [\App\Http\Controllers\ChatPinController::class, 'state']);
        Route::put('chats/{user:username}/pin', [\App\Http\Controllers\ChatPinController::class, 'pin']);
        Route::delete('chats/{user:username}/pin', [\App\Http\Controllers\ChatPinController::class, 'unpin']);
        Route::get('chats/{user:username}/archive', [\App\Http\Controllers\ChatArchiveController::class, 'state']);
        Route::put('chats/{user:username}/archive', [\App\Http\Controllers\ChatArchiveController::class, 'archive']);
        Route::delete('chats/{user:username}/archive', [\App\Http\Controllers\ChatArchiveController::class, 'unarchive']);
        Route::get('chats/{user:username}/search', [InboxController::class, 'search'])->middleware('throttle:60,1');
        // The photos and videos shared in this conversation, newest first.
        Route::get('chats/{user:username}/media', [InboxController::class, 'media'])->middleware('throttle:60,1');
        Route::get('chats/{user:username}/messages', [InboxController::class, 'messages']);
        Route::post('chats/{user:username}/messages', [InboxController::class, 'send'])->middleware('throttle:30,1');
        Route::put('chats/{user:username}/messages/{message}', [InboxController::class, 'edit'])->whereNumber('message')->middleware('throttle:30,1');
        Route::delete('chats/{user:username}/messages/{message}', [InboxController::class, 'destroyMessage'])->whereNumber('message')->middleware('throttle:30,1');
        Route::post('chats/{user:username}/messages/{message}/react', [InboxController::class, 'react'])->whereNumber('message')->middleware('throttle:60,1');
        Route::post('chats/{user:username}/typing', [InboxController::class, 'typing'])->middleware('throttle:120,1');
        Route::get('chats/{user:username}/typing', [InboxController::class, 'typingState'])->middleware('throttle:120,1');

        Route::get('groups', [GroupController::class, 'index'])->middleware('throttle:60,1');
        Route::post('groups', [GroupController::class, 'store'])->middleware('throttle:10,1');
        Route::get('groups/{group:slug}', [GroupController::class, 'show'])->middleware('throttle:60,1');
        Route::put('groups/{group:slug}', [GroupController::class, 'update'])->middleware('throttle:20,1');
        Route::delete('groups/{group:slug}', [GroupController::class, 'destroy'])->middleware('throttle:20,1');
        Route::get('groups/{group:slug}/members', [GroupController::class, 'members'])->middleware('throttle:60,1');
        Route::post('groups/{group:slug}/cover', [GroupController::class, 'cover'])->middleware('throttle:20,1');
        Route::post('groups/{group:slug}/invite', [GroupController::class, 'invite'])->middleware('throttle:20,1');
        Route::post('groups/{group:slug}/members/{username}/role', [GroupController::class, 'setRole'])->middleware('throttle:30,1');
        Route::delete('groups/{group:slug}/members/{username}', [GroupController::class, 'removeMember'])->middleware('throttle:30,1');
        Route::post('groups/{group:slug}/join', [GroupController::class, 'join'])->middleware('throttle:20,1');
        Route::post('groups/{group:slug}/leave', [GroupController::class, 'leave'])->middleware('throttle:20,1');
        Route::post('groups/{group:slug}/posts', [GroupController::class, 'post'])->middleware('throttle:20,1');
        Route::get('groups/{group:slug}/requests', [GroupController::class, 'requests'])->middleware('throttle:60,1');
        Route::post('groups/{group:slug}/requests/{joinRequest}/approve', [GroupController::class, 'approve'])->whereNumber('joinRequest')->middleware('throttle:30,1');
        Route::post('groups/{group:slug}/requests/{joinRequest}/reject', [GroupController::class, 'reject'])->whereNumber('joinRequest')->middleware('throttle:30,1');
    });
});
