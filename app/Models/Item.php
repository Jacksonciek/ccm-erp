<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    // qty dan value sengaja tidak ada di sini: hanya Ledger yang boleh mengubah stok.
    protected $fillable = ['sku', 'name', 'kind', 'biz', 'uom', 'price', 'min', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'price' => 'integer', 'min' => 'integer', 'qty' => 'integer', 'value' => 'integer'];
    }

    public function recipe(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'menu_id');
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('active', true)->orderBy('sku');
    }

    /** Harga modal per satuan dalam rupiah. */
    public function cost(): float
    {
        if ($this->kind === 'menu') {
            return $this->recipe->sum(fn ($r) => $r->qty / 1000 * $r->item->cost());
        }

        return $this->qty ? $this->value / $this->qty * 1000 : 0;
    }

    /** Berapa yang masih bisa dijual, dalam satuan utuh. */
    public function available(): int
    {
        if ($this->kind !== 'menu') {
            return intdiv($this->qty, 1000);
        }

        return $this->recipe->isEmpty() ? 0 : max(0, $this->recipe->min(fn ($r) => intdiv($r->item->qty, max(1, $r->qty))));
    }

    public function isLow(): bool
    {
        return $this->kind !== 'menu' && $this->min > 0 && $this->qty <= $this->min;
    }
}
