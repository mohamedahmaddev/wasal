<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reporter_id', 'reported_id', 'post_id', 'comment_id', 'category', 'target_type', 'snapshot', 'reason', 'reviewed_at'])]
class Report extends Model
{
    /** The reasons a person can pick from when reporting. */
    public const CATEGORIES = [
        'spam' => 'سبام أو إعلانات',
        'harassment' => 'تنمّر أو إساءة',
        'hate' => 'كراهية أو تحريض',
        'nudity' => 'محتوى غير لائق',
        'violence' => 'عنف أو تهديد',
        'fake' => 'معلومات مضللة أو حساب مزيف',
        'other' => 'سبب تاني',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function categoryLabel(): ?string
    {
        return $this->category ? __(self::CATEGORIES[$this->category] ?? $this->category) : null;
    }

    /** post, comment or user: what the report is about. */
    public function targetType(): string
    {
        return $this->target_type ?: 'user';
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(Comment::class);
    }
}
