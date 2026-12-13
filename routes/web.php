<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\FollowRequestController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\MutedWordsController;
use App\Http\Controllers\MentionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\BlockController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\HashtagController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostPollController;
use App\Http\Controllers\HighlightController;
use App\Http\Controllers\Api\V1\DraftController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// Which commit this instance is running: lets a deploy be verified from outside
// without signing in. Public, read-only, no user data.
// The Android build sat in /download with nothing on the site pointing at it.
// Path is /mobile, not /app: nginx sends every /app* path to the Reverb socket.
// The build itself lives on the GitHub release, not on this host. Serving a
// hundred megabytes per install used up the free bandwidth and took the whole
// workspace down, so the site only points at it now.
$apk = config('wasal.apk');

Route::get('mobile', fn () => view('app.index', [
    'apkUrl' => $apk['url'],
    'apkBytes' => $apk['bytes'],
    'apkAt' => $apk['at'],
    'apkVersion' => $apk['version'],
]))->name('app.download');

// Every link already shared keeps working, it just lands on the release.
Route::get('download/wasal-flutter.apk', fn () => redirect()->away($apk['url']))->name('app.file');

Route::get('version', fn () => response()->json([
    'commit' => \App\Support\BuildCommit::current(),
    'at' => now()->toIso8601String(),
])->header('Cache-Control', 'no-store, max-age=0'))->name('version');

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1');
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');

    // Password reset: request a link by email, then set a new password.
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:3,1')->name('password.email');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.store');

    // The second step at sign-in: the password was right, the code is not in yet.
    Route::get('two-factor', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('two-factor', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.store');
    Route::post('two-factor/cancel', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');
});

// Uploads are checked per file: a chat photo or a private story is not a
// public link. The phone app reads them with signed URLs or a bearer token.
Route::get('media/{media}', [\App\Http\Controllers\MediaController::class, 'show'])
    ->whereNumber('media')
    ->middleware('media.access')
    ->name('media.show');

// A shared link has to open for someone who is not signed in. Without this the
// preview a friend sees is the login page, so a post and a profile stay
// readable for guests; everything that changes something still needs an account.
Route::get('posts/{post}', [PostController::class, 'show'])->name('posts.show');
Route::get('posts/{post}/likes', [PostController::class, 'likers'])->name('posts.likes')->whereNumber('post');
Route::get('posts/{post}/reposts', [PostController::class, 'reposters'])->name('posts.reposts')->whereNumber('post');
// A group or a page the owner opened to anyone opens for a guest too. The two
// words that are pages of their own, create, are left to the signed-in routes
// further down.
Route::get('groups/{group:slug}', [GroupController::class, 'show'])
    ->where('group', '(?!create$)[^/]+')->name('groups.show');
Route::get('pages/{page:slug}', [PageController::class, 'show'])
    ->where('page', '(?!create$)[^/]+')->name('pages.show');
Route::get('events', [EventController::class, 'index'])->name('events.index');
Route::get('events/calendar', [EventController::class, 'month'])->name('events.month');
Route::get('events/{event}', [EventController::class, 'show'])->whereNumber('event')->name('events.show');
// The calendar file is public for a public event: a phone asks for it without a session.
Route::get('events/{event}/calendar.ics', [EventController::class, 'calendar'])->whereNumber('event')->name('events.calendar')->middleware('throttle:60,1');
// A deploy can land before its migrations, and the site then serves code that
// asks the database for columns it does not have. That is exactly how every
// profile started returning 500 on Dec 9 while /up stayed green. This page
// answers 503 until the schema catches up, so a half-deployed site is visible
// from outside instead of only to the people hitting it.
Route::get('health', function () {
    $ran = \Illuminate\Support\Facades\DB::table('migrations')->pluck('migration')->all();
    $files = collect(glob(database_path('migrations/*.php')))
        ->map(fn (string $file) => basename($file, '.php'))
        ->all();
    $pending = array_values(array_diff($files, $ran));

    if ($pending !== []) {
        \Illuminate\Support\Facades\Log::warning('Deploy is ahead of the database', ['pending' => $pending]);
    }

    return response()->json([
        'ok' => $pending === [],
        'pending' => count($pending),
    ], $pending === [] ? 200 : 503);
})->middleware('throttle:60,1');

Route::view('privacy', 'text.privacy')->name('privacy');
Route::view('delete-account', 'text.delete-account')->name('account.deletion');
Route::get('@{user:username}', [ProfileController::class, 'show'])->name('profile.show');

// Google sends the consent screen back here. The URL is signed, so the only
// way in is a link this server made.
Route::get('oauth/google/callback', \App\Http\Controllers\OAuthCallbackController::class)
    ->name('oauth.google.callback');

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/', [FeedController::class, 'index'])->name('feed');
    Route::get('explore', [FeedController::class, 'explore'])->name('explore');
    Route::get('people', \App\Http\Controllers\PeopleController::class)->name('people');
    Route::get('welcome', [\App\Http\Controllers\OnboardingController::class, 'show'])->name('welcome');
    Route::post('welcome', [\App\Http\Controllers\OnboardingController::class, 'store'])->name('welcome.store')->middleware('throttle:20,1');
    Route::post('welcome/skip', [\App\Http\Controllers\OnboardingController::class, 'skip'])->name('welcome.skip')->middleware('throttle:20,1');
    Route::post('first-steps/hide', [\App\Http\Controllers\FirstStepsController::class, 'hide'])->name('first-steps.hide')->middleware('throttle:20,1');
    Route::post('first-steps/restore', [\App\Http\Controllers\FirstStepsController::class, 'restore'])->name('first-steps.restore')->middleware('throttle:20,1');
    Route::get('search', SearchController::class)->name('search');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password')->middleware('throttle:5,1');
    Route::post('settings/logout-all', [SettingsController::class, 'logoutEverywhere'])->name('settings.logoutAll');

    // The second step: scan a code, prove one, keep the recovery sheet.
    Route::get('settings/two-factor', [\App\Http\Controllers\TwoFactorSettingsController::class, 'show'])->name('settings.two-factor.show');
    Route::post('settings/two-factor', [\App\Http\Controllers\TwoFactorSettingsController::class, 'enable'])->name('settings.two-factor.enable')->middleware('throttle:10,1');
    Route::post('settings/two-factor/confirm', [\App\Http\Controllers\TwoFactorSettingsController::class, 'confirm'])->name('settings.two-factor.confirm')->middleware('throttle:10,1');
    Route::post('settings/two-factor/disable', [\App\Http\Controllers\TwoFactorSettingsController::class, 'disable'])->name('settings.two-factor.disable')->middleware('throttle:10,1');
    Route::post('settings/two-factor/recovery-codes', [\App\Http\Controllers\TwoFactorSettingsController::class, 'regenerate'])->name('settings.two-factor.regenerate')->middleware('throttle:10,1');
    Route::get('settings/two-factor/qr', [\App\Http\Controllers\TwoFactorSettingsController::class, 'qr'])->name('settings.two-factor.qr');
    Route::post('settings/delete-account', [SettingsController::class, 'destroyAccount'])->name('settings.deleteAccount')->middleware('throttle:3,1');
    Route::get('settings/export', [SettingsController::class, 'exportData'])->name('settings.export')->middleware('throttle:3,1');
    Route::post('settings/close-friends/{user}', [SettingsController::class, 'toggleCloseFriend'])->name('settings.close')->middleware('throttle:60,1');
    Route::post('settings/story-hidden/{user}', [SettingsController::class, 'toggleStoryHidden'])->name('settings.hidden')->middleware('throttle:60,1');
    Route::post('settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications')->middleware('throttle:30,1');
    Route::post('settings/muted-words', [MutedWordsController::class, 'store'])->name('settings.mutedWords.store')->middleware('throttle:30,1');
    Route::post('settings/private', [SettingsController::class, 'updatePrivate'])->name('settings.private')->middleware('throttle:30,1');
    Route::get('follow-requests', [FollowRequestController::class, 'index'])->name('followRequests.index');
    Route::post('follow-requests/{user}/accept', [FollowRequestController::class, 'accept'])->name('followRequests.accept')->middleware('throttle:60,1');
    Route::post('follow-requests/{user}/reject', [FollowRequestController::class, 'reject'])->name('followRequests.reject')->middleware('throttle:60,1');
    Route::delete('settings/muted-words/{word}', [MutedWordsController::class, 'destroy'])->name('settings.mutedWords.destroy')->middleware('throttle:30,1');
    Route::get('archive', \App\Http\Controllers\ArchiveController::class)->name('archive');
    Route::post('posts/{post}/archive', [PostController::class, 'archive'])->name('posts.archive')->middleware('throttle:30,1');
    Route::delete('posts/{post}/archive', [PostController::class, 'archiveDestroy'])->name('posts.archive.delete')->middleware('throttle:30,1');
    Route::get('search/suggest', [SearchController::class, 'suggest'])->name('search.suggest')->middleware(['throttle:90,1', 'json.poll']);

    Route::get('draft/post', [DraftController::class, 'show'])->name('draft.show');
    Route::put('draft/post', [DraftController::class, 'save'])->name('draft.save')->middleware('throttle:60,1');
    Route::delete('draft/post', [DraftController::class, 'destroy'])->name('draft.destroy');
    Route::post('posts', [PostController::class, 'store'])->name('posts.store')->middleware('throttle:20,1');
    Route::get('events/create', [EventController::class, 'create'])->name('events.create');
    Route::get('events/{event}/edit', [EventController::class, 'edit'])->whereNumber('event')->name('events.edit');
    Route::put('events/{event}', [EventController::class, 'update'])->whereNumber('event')->name('events.update')->middleware('throttle:20,1');
    Route::post('events', [EventController::class, 'store'])->name('events.store')->middleware('throttle:20,1');
    Route::post('events/{event}/join', [EventController::class, 'join'])->whereNumber('event')->name('events.join')->middleware('throttle:60,1');
    Route::post('events/{event}/invite', [EventController::class, 'invite'])->whereNumber('event')->name('events.invite')->middleware('throttle:20,1');
    Route::post('events/{event}/comments', [EventController::class, 'comment'])->whereNumber('event')->name('events.comment')->middleware('throttle:30,1');
    Route::delete('events/{event}/comments/{comment}', [EventController::class, 'uncomment'])->whereNumber('event')->whereNumber('comment')->name('events.uncomment')->middleware('throttle:30,1');
    Route::post('events/{event}/leave', [EventController::class, 'leave'])->whereNumber('event')->name('events.leave')->middleware('throttle:60,1');
    Route::delete('events/{event}', [EventController::class, 'destroy'])->whereNumber('event')->name('events.destroy');
    Route::get('posts/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('posts/{post}', [PostController::class, 'update'])->name('posts.update')->middleware('throttle:20,1');
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');

    Route::post('stories', [StoryController::class, 'store'])->name('stories.store')->middleware('throttle:20,1');
    Route::get('stories/archive', [StoryController::class, 'archive'])->name('stories.archive');
    Route::post('highlights', [HighlightController::class, 'store'])->name('highlights.store');
    Route::get('highlights/{highlight}', [HighlightController::class, 'show'])->name('highlights.show');
    Route::post('highlights/{highlight}/cover', [HighlightController::class, 'cover'])->name('highlights.cover');
    Route::delete('highlights/{highlight}', [HighlightController::class, 'destroy'])->name('highlights.destroy');
    Route::get('stories/@{user:username}', [StoryController::class, 'show'])->name('stories.show');
    Route::post('stories/{story}/view', [StoryController::class, 'view'])->name('stories.view')->whereNumber('story')->middleware('throttle:120,1');
    Route::get('stories/{story}/viewers', [StoryController::class, 'viewers'])->name('stories.viewers')->whereNumber('story');
    Route::post('stories/{story}/reply', [StoryController::class, 'reply'])->name('stories.reply')->whereNumber('story')->middleware('throttle:30,1');
    Route::post('stories/{story}/react', [StoryController::class, 'react'])->name('stories.react')->whereNumber('story')->middleware('throttle:60,1');
    Route::delete('stories/{story}', [StoryController::class, 'destroy'])->name('stories.destroy');

    // Pages: a public identity someone runs and others follow.
    Route::get('pages', [PageController::class, 'index'])->name('pages.index');
    Route::get('pages/create', [PageController::class, 'create'])->name('pages.create');
    Route::post('pages', [PageController::class, 'store'])->name('pages.store');
    Route::get('pages/{page:slug}/edit', [PageController::class, 'edit'])->name('pages.edit');
    Route::put('pages/{page:slug}', [PageController::class, 'update'])->name('pages.update');
    Route::delete('pages/{page:slug}', [PageController::class, 'destroy'])->name('pages.destroy');
    Route::post('pages/{page:slug}/follow', [PageController::class, 'follow'])->name('pages.follow');
    Route::post('pages/{page:slug}/posts', [PageController::class, 'post'])->middleware('throttle:20,1')->name('pages.posts.store');

    // Groups: a public group is readable by anyone, a private one by its members.
    Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
    Route::get('groups/create', [GroupController::class, 'create'])->name('groups.create');
    Route::post('groups', [GroupController::class, 'store'])->name('groups.store');
    Route::get('groups/{group:slug}/edit', [GroupController::class, 'edit'])->name('groups.edit');
    Route::put('groups/{group:slug}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('groups/{group:slug}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::get('groups/{group:slug}/members', [GroupController::class, 'members'])->name('groups.members');
    Route::post('groups/{group:slug}/invite', [GroupController::class, 'invite'])->name('groups.invite')->middleware('throttle:20,1');
    Route::post('groups/{group:slug}/members/{user}/role', [GroupController::class, 'setRole'])->name('groups.members.role');
    Route::delete('groups/{group:slug}/members/{user}', [GroupController::class, 'removeMember'])->name('groups.members.remove');
    Route::post('groups/{group:slug}/join', [GroupController::class, 'join'])->name('groups.join');
    Route::delete('groups/{group:slug}/request', [GroupController::class, 'cancelRequest'])->name('groups.request.cancel');
    Route::post('groups/{group:slug}/requests/{joinRequest}/approve', [GroupController::class, 'approve'])->name('groups.requests.approve');
    Route::delete('groups/{group:slug}/requests/{joinRequest}', [GroupController::class, 'reject'])->name('groups.requests.reject');
    Route::post('groups/{group:slug}/leave', [GroupController::class, 'leave'])->name('groups.leave');
    Route::post('groups/{group:slug}/posts', [GroupController::class, 'post'])->middleware('throttle:20,1')->name('groups.posts.store');

    Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('chat/unread', fn (\Illuminate\Http\Request $r) => response()->json(['count' => app(\App\Repositories\Contracts\MessageRepositoryInterface::class)->unreadCountFor($r->user()), 'notifications' => \App\Notifications\SocialActivity::exceptActors($r->user()->unreadNotifications(), $r->user()->blockedUserIds())->count()]))->name('chat.unread')->middleware(['throttle:60,1', 'json.poll']);
    Route::get('chat/@{user:username}', [ChatController::class, 'show'])->name('chat.show');
    Route::put('chat/@{user:username}/mute', [\App\Http\Controllers\ChatMuteController::class, 'mute'])->name('chat.mute');
    Route::delete('chat/@{user:username}/mute', [\App\Http\Controllers\ChatMuteController::class, 'unmute'])->name('chat.unmute');
    Route::put('chat/@{user:username}/pin', [\App\Http\Controllers\ChatPinController::class, 'pin'])->name('chat.pin');
    Route::post('chat/@{user:username}/archive', [\App\Http\Controllers\ChatArchiveController::class, 'archive'])->name('chat.archive');
    Route::post('chat/@{user:username}/archive/restore', [\App\Http\Controllers\ChatArchiveController::class, 'unarchive'])->name('chat.unarchive');
    Route::delete('chat/@{user:username}/pin', [\App\Http\Controllers\ChatPinController::class, 'unpin'])->name('chat.unpin');
    Route::get('chat/@{user:username}/search', [ChatController::class, 'search'])->name('chat.search')->middleware('throttle:60,1');
    Route::get('chat/forward-targets', [ChatController::class, 'forwardTargets'])->name('chat.forward-targets')->middleware('throttle:60,1');
    // One search across every conversation, not just the one on screen.
    Route::get('chat/search', [ChatController::class, 'searchAll'])->name('chat.searchAll')->middleware('throttle:60,1');
    // The photos and videos of one conversation, on a page of their own.
    Route::get('chat/@{user:username}/media', [ChatController::class, 'media'])->name('chat.media')->middleware('throttle:60,1');
    Route::get('chat/@{user:username}/messages', [ChatController::class, 'messages'])->name('chat.messages')->middleware('throttle:60,1,web-chat-read:');
    Route::post('chat/@{user:username}/typing', [ChatController::class, 'typing'])->name('chat.typing')->middleware('throttle:120,1,web-chat-typing:');
    Route::post('chat/@{user:username}/messages/delete', [ChatController::class, 'destroyMany'])->name('chat.delete')->middleware('throttle:30,1');
    Route::put('chat/@{user:username}/messages/{message}', [ChatController::class, 'update'])->whereNumber('message')->name('chat.update')->middleware('throttle:30,1');
    Route::post('chat/@{user:username}/messages/{message}/react', [ChatController::class, 'react'])->whereNumber('message')->name('chat.react')->middleware('throttle:60,1');
    Route::post('chat/@{user:username}', [ChatController::class, 'store'])->name('chat.store');

    // Voice and video calls: the page holds the WebRTC connection, these routes
    // only carry the ring, the answer and the ICE candidates between two people.
    Route::get('calls/ice', [CallController::class, 'iceServers'])->name('calls.ice')->middleware('json.poll');
    Route::get('calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('calls/pending', [CallController::class, 'pending'])->name('calls.pending')->middleware(['throttle:60,1', 'json.poll']);
    Route::post('calls', [CallController::class, 'start'])->name('calls.start')->middleware('throttle:30,1');
    Route::get('calls/{call}', [CallController::class, 'show'])->whereNumber('call')->name('calls.show');
    Route::post('calls/{call}/answer', [CallController::class, 'answer'])->whereNumber('call')->name('calls.answer')->middleware('throttle:60,1');
    Route::post('calls/{call}/decline', [CallController::class, 'decline'])->whereNumber('call')->name('calls.decline')->middleware('throttle:60,1');
    Route::get('calls/{call}/ice', [CallController::class, 'candidates'])->whereNumber('call')->name('calls.ice.get')->middleware(['throttle:240,1', 'json.poll']);
    Route::post('calls/{call}/ice', [CallController::class, 'ice'])->whereNumber('call')->name('calls.ice.post')->middleware('throttle:240,1');
    Route::post('calls/{call}/end', [CallController::class, 'end'])->whereNumber('call')->name('calls.end')->middleware('throttle:60,1');

    Route::post('posts/{post}/like', [LikeController::class, 'toggle'])->name('posts.like')->middleware('throttle:60,1');
    Route::post('posts/{post}/comments', [CommentController::class, 'store'])->name('posts.comments.store')->middleware('throttle:30,1');
    Route::put('comments/{comment}', [CommentController::class, 'update'])->name('comments.update')->middleware('throttle:30,1');
    Route::post('comments/{comment}/react', [CommentController::class, 'react'])->name('comments.react')->middleware('throttle:120,1');
    Route::post('comments/{comment}/pin', [CommentController::class, 'pin'])->name('comments.pin')->middleware('throttle:30,1');
    Route::post('posts/{post}/pin', [PostController::class, 'pin'])->name('posts.pin')->middleware('throttle:20,1');
    Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

    Route::post('users/{user}/follow', [FollowController::class, 'toggle'])->name('users.follow')->middleware('throttle:30,1');
    Route::post('users/{user}/block', [BlockController::class, 'toggle'])->name('users.block');
    Route::post('settings/muted/{user}', [SettingsController::class, 'toggleMute'])->name('settings.mute')->middleware('throttle:60,1');
    Route::post('users/{user}/report', [ReportController::class, 'store'])->name('users.report');
    Route::post('posts/{post}/report', [ReportController::class, 'storePost'])->name('posts.report')->middleware('throttle:10,1');
    Route::post('posts/{post}/share', [PostController::class, 'share'])->name('posts.share')->middleware('throttle:20,1');
    Route::post('posts/{post}/hide', [PostController::class, 'hide'])->name('posts.hide')->middleware('throttle:60,1');
    Route::post('comments/{comment}/report', [ReportController::class, 'storeComment'])->name('comments.report')->middleware('throttle:10,1');

    Route::post('posts/{post}/repost', [PostController::class, 'repost'])->name('posts.repost')->middleware('throttle:30,1');
    Route::post('posts/{post}/save', [PostController::class, 'save'])->name('posts.save')->middleware('throttle:60,1');
    Route::post('posts/{post}/poll/vote', [PostPollController::class, 'vote'])->name('posts.poll.vote')->middleware('throttle:60,1');
    Route::get('saved', [PostController::class, 'saved'])->name('posts.saved');
    Route::get('hashtags', [HashtagController::class, 'index'])->name('hashtags.index');
    Route::get('hashtags/{hashtag:name}', [HashtagController::class, 'show'])->name('hashtags.show');
    Route::post('hashtags/{hashtag:name}/follow', [HashtagController::class, 'toggleFollow'])->name('hashtags.follow')->middleware('throttle:60,1');

    Route::get('mentions', [MentionController::class, 'index'])->name('mentions');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::post('notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');

    Route::get('profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar')->middleware('throttle:20,1');
    Route::post('profile/cover', [ProfileController::class, 'cover'])->name('profile.cover')->middleware('throttle:20,1');
    Route::delete('profile/avatar', [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove')->middleware('throttle:20,1');
    Route::delete('profile/cover', [ProfileController::class, 'removeCover'])->name('profile.cover.remove')->middleware('throttle:20,1');
    Route::get('qr/@{user:username}', [\App\Http\Controllers\ProfileQrController::class, 'show'])->name('profile.qr')->middleware('throttle:60,1');
    Route::get('@{user:username}/visitors', [ProfileController::class, 'visitors'])->name('profile.visitors');
    Route::get('@{user:username}/followers', [ProfileController::class, 'followers'])->name('profile.followers');
    Route::get('@{user:username}/following', [ProfileController::class, 'following'])->name('profile.following');
});

Route::get('lang/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['ar', 'en'], true), 404);
    session(['locale' => $locale]);

    // Go back to the page being read. The browser's referer is the page the
    // person is on, so it is preferred over the remembered URL: a background
    // poll can sit in that slot, and landing there shows raw JSON.
    $home = url('/');
    $referer = (string) request()->headers->get('referer');
    $polling = ['/calls/pending', '/calls/ice', '/search/suggest', '/chat/unread', '/version'];

    $internal = $referer !== '' && str_starts_with($referer, $home);
    foreach ($polling as $path) {
        if (str_contains((string) parse_url($referer, PHP_URL_PATH), $path)) {
            $internal = false;
        }
    }

    return redirect()->to($internal ? $referer : $home);
})->name('lang.switch');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('users', [DashboardController::class, 'users'])->name('users');
    Route::post('users/{user}/password', [DashboardController::class, 'issuePassword'])->name('users.password');
    Route::post('users/{user}/toggle-admin', [DashboardController::class, 'toggleAdmin'])->name('users.toggle-admin');
    Route::post('settings', [DashboardController::class, 'saveSettings'])->name('settings')->middleware('throttle:20,1');
    Route::delete('users/{user}', [DashboardController::class, 'destroyUser'])->name('users.destroy');
    Route::get('push', [\App\Http\Controllers\Admin\PushSettingsController::class, 'index'])->name('push');
    Route::get('push/connect', \App\Http\Controllers\OAuthStartController::class)->name('push.connect');
    Route::post('push', [\App\Http\Controllers\Admin\PushSettingsController::class, 'save'])->name('push.save')->middleware('throttle:10,1');
    Route::post('push/test', [\App\Http\Controllers\Admin\PushSettingsController::class, 'test'])->name('push.test')->middleware('throttle:10,1');
    Route::post('push/probe', [\App\Http\Controllers\Admin\PushSettingsController::class, 'probe'])->name('push.probe')->middleware('throttle:10,1');
    Route::get('posts', [DashboardController::class, 'posts'])->name('posts');
    Route::delete('posts/{post}', [DashboardController::class, 'destroyPost'])->name('posts.destroy');
    Route::get('reports', [DashboardController::class, 'reports'])->name('reports');
    Route::post('reports/{report}/review', [DashboardController::class, 'reviewReport'])->name('reports.review');
});

