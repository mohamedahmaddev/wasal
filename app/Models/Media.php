<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['folder', 'mime', 'byte_size', 'data'];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['byte_size' => 'integer'];
    }

    /** Raw bytes, whichever way the driver hands bytea back. */
    public function bytes(): string
    {
        $data = $this->getRawOriginal('data');

        if (is_resource($data)) {
            $data = stream_get_contents($data);
        }

        return (string) $data;
    }
}
