<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function note(string $action, string $detail, ?int $userId = null): void
    {
        static::create(['user_id' => $userId ?? auth()->id(), 'action' => $action, 'detail' => $detail, 'ip' => request()?->ip(), 'created_at' => now()]);
    }
}
