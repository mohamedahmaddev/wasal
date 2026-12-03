<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['user_id', 'thumb_id', 'folder', 'mime', 'byte_size', 'data'];

    /** Bytes go in base64-encoded: a NUL byte breaks an inlined SQL string. */
    public function setDataAttribute(?string $value): void
    {
        $this->attributes['data'] = base64_encode((string) $value);
    }

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['byte_size' => 'integer'];
    }

    public function bytes(): string
    {
        $raw = $this->getRawOriginal('data');

        if (is_resource($raw)) {
            $raw = stream_get_contents($raw);
        }

        return (string) base64_decode((string) $raw, true);
    }
}
