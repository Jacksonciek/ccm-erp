<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Toko atau cabang tempat karyawan dijadwalkan. */
class Store extends Model
{
    protected $fillable = ['name', 'active', 'starts', 'ends'];

    protected $casts = ['active' => 'boolean'];
}
