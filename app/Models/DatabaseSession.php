<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the database session driver, so signing out everywhere can go
 * through a model instead of a raw table query.
 */
class DatabaseSession extends Model
{
    protected $table = 'sessions';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];
}
