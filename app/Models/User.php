<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'role', 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean'];
    }

    public function isOwner(): bool
    {
        return $this->role === 'pemilik';
    }

    /** Pemilik dan admin boleh mengelola; kasir hanya menjual. */
    public function manages(): bool
    {
        return in_array($this->role, ['pemilik', 'admin'], true);
    }

    public function openShift(): ?Shift
    {
        return Shift::where('user_id', $this->id)->whereNull('closed_at')->latest('id')->first();
    }
}
