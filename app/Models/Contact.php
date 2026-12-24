<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    protected $fillable = ['kind', 'name', 'detail', 'amount', 'biz', 'active', 'leave_days'];

    protected $casts = ['active' => 'boolean', 'amount' => 'integer', 'leave_days' => 'integer'];

    public function scopeActive(Builder $q, string $kind): void
    {
        $q->where('kind', $kind)->where('active', true)->orderBy('name');
    }
}
