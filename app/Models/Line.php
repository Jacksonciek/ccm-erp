<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Line extends Model
{
    public $timestamps = false;

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
