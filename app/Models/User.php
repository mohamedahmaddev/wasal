<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;


#[Fillable(['name', 'username', 'email', 'password', 'bio', 'avatar', 'cover', 'story_privacy', 'message_privacy', 'presence_privacy', 'is_private'])]
#[Hidden(['password', 'remember_token', 'browser_session_generation', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'name_changed_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_private' => 'boolean',
            'last_seen_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'first_steps_hidden_at' => 'datetime',
            'muted_notification_kinds' => 'array',
            'calls_seen_at' => 'datetime',
            'deleted_at' => 'datetime',
            // The authenticator secret and the recovery codes never leave the
            // server in the clear: both are encrypted with the app key.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Handles are stored and matched in lowercase: a link someone types as
     * @Sara must reach the same account as @sara.
     */
    public static function normalizeUsername(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    /** Route binding by username ignores case, so /@Sara opens /@sara. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $field = $field ?? $this->getRouteKeyName();

        if ($field === 'username') {
            return $query->whereRaw('lower(username) = ?', [self::normalizeUsername((string) $value)]);
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }

    /**
     * A throwaway account we made while building: the address is on
     * example.com, which cannot receive mail, so nobody real can own it.
     */
    public function isTestAccount(): bool
    {
        return str_ends_with(strtolower((string) $this->email), '@example.com');
    }

    /**
     * People to show in a list: everyone but the throwaway accounts we made
     * while building. Those are not people anyone can meet.
     */
    public function scopeRealAccounts($query)
    {
        return $query->whereRaw('lower(email) not like ?', ['%@example.com']);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function stories(): HasMany
    {
        return $this->hasMany(Story::class);
    }

    /** Pinned stories on the profile, newest first. */
    public function highlights(): HasMany
    {
        return $this->hasMany(StoryHighlight::class)->latest();
    }

    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    /** Users this user follows. */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'followed_id')->withTimestamps();
    }

    /** People waiting for me to accept their follow request. */
    public function followRequests(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follow_requests', 'target_id', 'requester_id')->withTimestamps();
    }

    /** The private accounts I asked to follow. */
    public function sentFollowRequests(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follow_requests', 'requester_id', 'target_id')->withTimestamps();
    }

    /** Users who follow this user. */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'followed_id', 'follower_id')->withTimestamps();
    }

    /**
     * A private account shows its posts and its connections only to the people
     * it approved, and to itself.
     */
    public function visibleTo(User $viewer): bool
    {
        return $this->id === $viewer->id || ! $this->is_private || $viewer->isFollowing($this);
    }

    public function isFollowing(User $user): bool
    {
        return $this->following()->where('followed_id', $user->id)->exists();
    }

    /** Posts this user saved from the post menu. */
    /** Pages this person follows. */
    public function followedPages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class, 'page_followers')->withTimestamps();
    }

    /** The groups this person belongs to. */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_members')->withPivot('role')->withTimestamps();
    }

    public function savedPosts(): BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Post::class, 'saved_posts')->withTimestamps();
    }

    /** Is this post in my saved list? Read once for the page, not once per card. */
    public function hasSavedPost(int $postId): bool
    {
        $ids = \App\Support\PerRequest::remember('wasal.saved.'.$this->getKey(), fn () => $this->savedPosts()->pluck('posts.id')->all());

        return in_array($postId, $ids, true);
    }

    /** Forgets the saved list, for a request that changes it. */
    public function forgetSavedPosts(): void
    {
        \App\Support\PerRequest::forget('wasal.saved.'.$this->getKey());
    }

    /** Users this user has blocked. */
    /**
     * Cut the phone tokens off. Changing or resetting a password does this, so a
     * stolen token cannot outlive the password it was issued under.
     */
    public function revokeApiTokens(?int $exceptId = null): void
    {
        \App\Models\ApiToken::where('user_id', $this->id)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->delete();
    }

    /** Rotate the account generation instead of enumerating the session store. */
    public function revokeBrowserSessions(?\Illuminate\Session\Store $keep = null): void
    {
        $this->forceFill([
            'browser_session_generation' => \Illuminate\Support\Str::random(40),
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();

        if ($keep !== null) {
            $keep->put(\App\Http\Middleware\CheckBrowserSession::KEY, $this->browser_session_generation);
            $keep->regenerate(true);
        }
    }

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocks', 'blocker_id', 'blocked_id')->withTimestamps();
    }

    /** People who blocked this user: their posts stay out of this user's feeds too. */
    public function blockedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocks', 'blocked_id', 'blocker_id')->withTimestamps();
    }

    /**
     * People who blocked me, read once for the request.
     *
     * A chat list asks each row whether the other person blocked me. Read from
     * their own lists that is a query per row; read from mine it is one for the
     * whole screen.
     */
    public function blockedMeIds(): \Illuminate\Support\Collection
    {
        return \App\Support\PerRequest::remember('wasal.blockedme.'.$this->getKey(), fn () => $this->blockedBy()->pluck('users.id'));
    }

    public function forgetBlockedMe(): void
    {
        \App\Support\PerRequest::forget('wasal.blockedme.'.$this->getKey());
    }

    /**
     * A blocked person is still on some screens (an old conversation, a list),
     * so their name is drawn ashen: present, but plainly not there.
     */
    public function isGoneFor(?User $viewer): bool
    {
        return $viewer !== null && $viewer->id !== $this->id && $viewer->hasBlocked($this);
    }

    /** The class to hang on the name, empty while the person is there. */
    public function nameClass(?User $viewer): string
    {
        return $this->isGoneFor($viewer) ? 'name-gone' : '';
    }

    public function hasBlocked(User $user): bool
    {
        // Answered from the list read once for this request: a page of cards
        // asks this once per card.
        return $this->blockedUserIds()->contains($user->id);
    }

    public function isBlockedBy(User $user): bool
    {
        return $user->hasBlocked($this);
    }

    /** Posts this user asked not to see in their feed. */
    public function hiddenPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'hidden_posts', 'user_id', 'post_id')->withTimestamps();
    }

    public function hiddenPostIds(): \Illuminate\Support\Collection
    {
        return $this->hiddenPosts()->pluck('posts.id');
    }

    /** The words this person asked never to see in the feed. */
    public function mutedWords(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MutedWord::class);
    }

    /** The topics this person follows, whose posts reach the latest feed. */
    public function followedHashtags(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class, 'hashtag_follows')->withTimestamps();
    }

    /** IDs of users blocked in either direction, read through the relationships. */
    public function blockedUserIds(): \Illuminate\Support\Collection
    {
        return \App\Support\PerRequest::remember('wasal.blocked.'.$this->getKey(), fn () => $this->blockedUsers()->pluck('users.id')
            ->merge($this->blockedBy()->pluck('users.id'))
            ->unique()
            ->values());
    }

    /** Forgets the block list, for a request that changes it. */
    public function forgetBlockedUsers(): void
    {
        \App\Support\PerRequest::forget('wasal.blocked.'.$this->getKey());
    }

    /** People whose posts this user muted: still visitable, just out of the streams. */
    public function mutedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'muted_users', 'owner_id', 'muted_id')->withTimestamps();
    }

    public function mutedUserIds(): \Illuminate\Support\Collection
    {
        return \App\Support\PerRequest::remember('wasal.muted.'.$this->getKey(), fn () => $this->mutedUsers()->pluck('users.id'));
    }

    public function hasMuted(User $user): bool
    {
        return $this->mutedUserIds()->contains($user->id);
    }

    /** Forgets the muted list, for a request that changes it. */
    public function forgetMutedUsers(): void
    {
        \App\Support\PerRequest::forget('wasal.muted.'.$this->getKey());
    }

    /** Authors kept out of this user's feeds: blocked in either direction, or muted. */
    public function hiddenAuthorIds(): \Illuminate\Support\Collection
    {
        return $this->blockedUserIds()->merge($this->mutedUserIds())->unique()->values();
    }

    /** Can this user view $user's stories? */
    /** People this user counts as close friends (for close-friends stories). */
    public function closeFriends(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'close_friends', 'owner_id', 'friend_id')->withTimestamps();
    }

    /** People this user hides their stories from. */
    public function storyHidden(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'story_hidden', 'owner_id', 'hidden_id')->withTimestamps();
    }

    /** Can this user see one specific story? */
    public function canViewStory(\App\Models\Story $story): bool
    {
        if ($this->id === $story->user_id) {
            return true;
        }

        $author = $story->user;

        if ($author === null || $this->hasBlocked($author) || $author->hasBlocked($this)) {
            return false;
        }

        // A private account's story follows the account, not the story's own
        // audience: the people it approved see it, and nobody else does.
        if ($author->is_private && ! $author->visibleTo($this)) {
            return false;
        }

        // The hide-from list wins over every audience level.
        if ($author->storyHidden()->where('hidden_id', $this->id)->exists()) {
            return false;
        }

        // A story without its own choice follows the account default.
        $audience = $story->audience ?: ($author->story_privacy === 'followers' ? 'followers' : 'everyone');

        return match ($audience) {
            'close' => $author->closeFriends()->where('friend_id', $this->id)->exists(),
            'followers' => $author->followers()->where('follower_id', $this->id)->exists(),
            default => true,
        };
    }

    public function canViewStoriesOf(User $user): bool
    {
        if ($this->id === $user->id) {
            return true;
        }

        if ($this->hasBlocked($user) || $user->hasBlocked($this)) {
            return false;
        }

        // Same rule as one story: a private account's stories are for the
        // followers it approved.
        if ($user->is_private) {
            return $user->visibleTo($this);
        }

        if ($user->story_privacy === 'followers') {
            return $user->followers()->where('follower_id', $this->id)->exists();
        }

        return true;
    }

    /** Seen in the last five minutes. */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(5));
    }

    /**
     * Whether this person lets $viewer read anything about their presence: the
     * green dot, the typing hint, the "last seen" line. One rule, so a new
     * surface cannot quietly forget the setting or a block.
     */
    public function sharesPresenceWith(User $viewer): bool
    {
        if ($viewer->id === $this->id) {
            return false;
        }

        // Both directions, answered from the viewer's own two lists instead of
        // asking each partner's: the inbox does this once per conversation.
        if ($viewer->hasBlocked($this) || $viewer->blockedMeIds()->contains($this->id)) {
            return false;
        }

        if ($this->presence_privacy === 'nobody') {
            return false;
        }

        return $this->presence_privacy !== 'followers'
            || $this->followers()->where('follower_id', $viewer->id)->exists();
    }

    /**
     * What $viewer is allowed to read about this person's presence, or null
     * when the setting, a block or the audience keeps it private.
     */
    public function presenceLabel(User $viewer): ?string
    {
        if (! $this->sharesPresenceWith($viewer)) {
            return null;
        }

        if ($this->isOnline()) {
            return __('متصل الآن');
        }

        return $this->last_seen_at === null
            ? null
            : __('آخر ظهور').' '.$this->last_seen_at->diffForHumans(short: true);
    }

    /**
     * How many people the viewer follows who also follow this person. It is
     * the cheapest social proof a profile can show: "you two know the same
     * crowd", which is exactly what someone deciding to follow wants to know.
     */
    public function mutualFollowersCount(User $viewer): int
    {
        if ($viewer->id === $this->id) {
            return 0;
        }

        return $this->followers()->whereIn('users.id', $viewer->following()->pluck('users.id'))->count();
    }

    /** Can this user send messages to $user? */
    public function canMessage(User $user): bool
    {
        if ($this->id === $user->id) {
            return false;
        }

        if ($this->hasBlocked($user) || $user->hasBlocked($this)) {
            return false;
        }

        if ($user->message_privacy === 'everyone') {
            return true;
        }

        if ($user->message_privacy === 'followers') {
            return $user->followers()->where('follower_id', $this->id)->exists();
        }

        return false;
    }

    /** Does this account ask for a six-digit code as well as the password? */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /**
     * A code from the app, or one of the recovery codes. A recovery code is
     * spent the moment it is used, so the same slip of paper cannot work twice.
     */
    public function verifyTwoFactor(string $code): bool
    {
        if (! $this->hasTwoFactor()) {
            return false;
        }

        $code = trim($code);

        if (\App\Support\Totp::verify((string) $this->two_factor_secret, $code)) {
            return true;
        }

        $hashes = $this->two_factor_recovery_codes ?? [];

        foreach ($hashes as $index => $hash) {
            if (\Illuminate\Support\Facades\Hash::check($code, $hash)) {
                unset($hashes[$index]);
                $this->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    /** The uploaded cover, or null when the gradient should show instead. */
    public function coverUrl(): ?string
    {
        return $this->cover ? \App\Services\MediaService::signedUrlFor($this->cover) : null;
    }

    public function avatarUrl(): string
    {
        return $this->avatar
            ? \App\Services\MediaService::signedUrlFor($this->avatar)
            : 'https://ui-avatars.com/api/?name='.urlencode($this->name).'&background=0d9488&color=fff';
    }
}
