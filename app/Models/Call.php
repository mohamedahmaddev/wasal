<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A voice or video call between two people, and how it ended. */
#[Fillable(['caller_id', 'callee_id', 'kind', 'status', 'offer', 'answer', 'answered_at', 'ended_at', 'ended_by'])]
class Call extends Model
{
    public const KIND_AUDIO = 'audio';
    public const KIND_VIDEO = 'video';

    public const STATUS_RINGING = 'ringing';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_ENDED = 'ended';
    public const STATUS_MISSED = 'missed';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offer' => 'array',
            'answer' => 'array',
            'answered_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_id');
    }

    public function otherSideId(int $userId): int
    {
        return $userId === $this->caller_id ? $this->callee_id : $this->caller_id;
    }

    public function involves(int $userId): bool
    {
        return $userId === $this->caller_id || $userId === $this->callee_id;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_RINGING, self::STATUS_ACCEPTED], true);
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'status' => $this->status,
            'caller' => ['id' => $this->caller_id, 'name' => $this->caller?->name, 'username' => $this->caller?->username, 'avatar' => $this->caller?->avatarUrl()],
            'callee' => ['id' => $this->callee_id, 'name' => $this->callee?->name, 'username' => $this->callee?->username, 'avatar' => $this->callee?->avatarUrl()],
            'offer' => $this->offer,
            'answer' => $this->answer,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
