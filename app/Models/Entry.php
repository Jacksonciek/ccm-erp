<?php

namespace App\Models;

use App\Services\Engine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Hanya untuk dibaca. Menulis ke buku selalu lewat App\Services\Ledger. */
class Entry extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $casts = ['created_at' => 'datetime', 'cash' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class)->orderBy('id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(Move::class)->orderBy('id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Jurnal balik yang membatalkan transaksi ini, bila ada. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of');
    }

    /** Transaksi yang masih berlaku: bukan pembatalan dan belum dibatalkan. */
    public function scopeLive(Builder $q): void
    {
        $q->whereNull('entries.reversal_of')->whereDoesntHave('reversal');
    }

    public function number(): string
    {
        return app(Engine::class)->kind($this->kind)['prefix'].'-'.str_pad($this->id, 5, '0', STR_PAD_LEFT);
    }

    public function kindName(): string
    {
        return app(Engine::class)->kind($this->kind)['name'];
    }

    public function details(): array
    {
        return json_decode($this->meta, true)['detail'] ?? [];
    }

    /** Jumlah tiap barang yang sudah diretur atau diterima lewat transaksi lanjutan. */
    public function done(): array
    {
        $done = [];
        foreach (self::live()->where('parent_id', $this->id)->pluck('meta') as $meta) {
            foreach (json_decode($meta, true)['done'] ?? [] as $item => $qty) {
                $done[$item] = ($done[$item] ?? 0) + $qty;
            }
        }

        return $done;
    }
}
