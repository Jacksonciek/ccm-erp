<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ingredient extends Model
{
    public $timestamps = false;

    protected $fillable = ['menu_id', 'item_id', 'qty'];

    protected $casts = ['qty' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
