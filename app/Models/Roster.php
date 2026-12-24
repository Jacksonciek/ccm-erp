<?php

namespace App\Models;

use App\Services\Rosters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Keadaan satu karyawan pada satu tanggal. "jadwal" berubah menjadi "hadir" atau alasan tidak masuk saat diabsen. */
class Roster extends Model
{
    public const STATUS = ['jadwal' => 'Dijadwalkan', 'hadir' => 'Hadir', 'libur' => 'Libur', 'cuti' => 'Cuti', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'];

    protected $fillable = ['contact_id', 'date', 'status', 'store_id', 'note', 'user_id', 'starts', 'ends', 'came_at', 'left_at'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function working(): bool
    {
        return in_array($this->status, ['jadwal', 'hadir'], true);
    }

    /** Jam sebenarnya bila sudah diabsen, selain itu jam menurut jadwal. */
    public function hours(bool $actual = true): string
    {
        [$a, $b] = $actual && $this->came_at ? [$this->came_at, $this->left_at] : [$this->starts, $this->ends];

        return $a ? str_replace(':', '.', $b ? "{$a}–{$b}" : "masuk $a") : '';
    }

    /** Terlambat berapa menit. */
    public function late(): int
    {
        return $this->came_at && $this->starts ? max(0, Rosters::minutes($this->came_at) - Rosters::minutes($this->starts)) : 0;
    }

    /** Lama bekerja dalam menit; 0 selama jam pulangnya belum diisi. */
    public function worked(): int
    {
        return $this->came_at && $this->left_at ? Rosters::minutes($this->left_at) - Rosters::minutes($this->came_at) : 0;
    }

    /** Belum diabsen, atau sudah datang tetapi jam pulangnya belum diisi. */
    public function unfinished(): bool
    {
        return $this->status === 'jadwal' || ($this->status === 'hadir' && $this->came_at && ! $this->left_at);
    }

    public function text(): string
    {
        return self::STATUS[$this->status].($this->store && $this->status !== 'libur' ? ', '.$this->store->name : '').($this->working() ? ' '.$this->hours() : '');
    }
}
