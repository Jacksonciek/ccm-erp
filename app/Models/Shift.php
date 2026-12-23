<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'opening' => 'integer', 'expected' => 'integer', 'counted' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Uang tunai yang seharusnya ada: modal awal ditambah semua uang tunai masuk dan keluar selama shift. */
    public function expectedCash(): int
    {
        return $this->opening + (int) Line::where('acc', '1-1100')
            ->whereHas('entry', fn ($q) => $q->where('shift_id', $this->id))->selectRaw('coalesce(sum(d - c), 0) as v')->value('v');
    }
}
