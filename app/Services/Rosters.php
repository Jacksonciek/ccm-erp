<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Roster;
use App\Models\Store;
use App\Support\RuleViolation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Satu-satunya pintu untuk mengisi jadwal dan absen. */
class Rosters
{
    /**
     * @param  list<string>  $dates  semua tersimpan, atau tidak sama sekali
     * @param  array{starts?: ?string, ends?: ?string, came_at?: ?string, left_at?: ?string}  $time  jam jadwal yang kosong mengikuti jadwal lama, lalu jam tokonya
     */
    public static function put(Contact $c, array $dates, string $status, ?int $storeId = null, ?string $note = null, array $time = []): void
    {
        if (! $dates) {
            return;
        }
        DB::transaction(function () use ($c, $dates, $status, $storeId, $note, $time) {
            $c = Contact::whereKey($c->id)->lockForUpdate()->first();
            $future = max($dates) > today()->toDateString();
            if ($future && in_array($status, ['hadir', 'alpa'], true)) {
                throw new RuleViolation('Hadir dan alpa baru bisa diisi pada harinya.');
            }
            if ($future && ! $c->active) {
                throw new RuleViolation("$c->name sudah tidak aktif, jadi tidak bisa dijadwalkan.");
            }
            if (! $storeId && in_array($status, ['jadwal', 'hadir'], true)) {
                throw new RuleViolation('Pilih tokonya.');
            }
            // Toko lama tetap diingat saat orangnya tidak masuk, supaya terlihat toko mana yang kekurangan.
            $data = ['status' => $status, 'note' => $note, 'user_id' => auth()->id()] + ($storeId || $status === 'libur' ? ['store_id' => $status === 'libur' ? null : $storeId] : []);
            $store = Store::find($storeId);
            foreach ($dates as $date) {
                $row = Roster::firstOrNew(['contact_id' => $c->id, 'date' => $date]);
                $old = $row->store_id === $storeId ? $row : null;
                $row->fill($data + ['came_at' => $status === 'hadir' ? $time['came_at'] ?? null : null, 'left_at' => $status === 'hadir' ? $time['left_at'] ?? null : null]);
                if ($row->working()) {
                    $row->fill(['starts' => $time['starts'] ?? $old->starts ?? $store->starts, 'ends' => $time['ends'] ?? $old->ends ?? $store->ends]);
                } elseif ($status === 'libur') {
                    $row->fill(['starts' => null, 'ends' => null]);
                }
                self::checkHours($row);
                $row->save();
            }
            if ($status === 'cuti') {
                foreach (array_unique(array_map(fn ($d) => substr($d, 0, 4), $dates)) as $year) {
                    if (($left = self::leaveLeft($c, $year)) < 0) {
                        throw new RuleViolation("Jatah cuti $c->name tahun $year hanya $c->leave_days hari, jadi ini kelebihan ".abs($left).' hari. Kurangi harinya, atau catat sebagai izin.');
                    }
                }
            }
        }, attempts: 3);
    }

    private static function checkHours(Roster $row): void
    {
        if ($row->starts && $row->ends <= $row->starts) {
            throw new RuleViolation('Jam pulang harus sesudah jam masuk: '.$row->hours(false).'.');
        }
        if ($row->left_at && ! $row->came_at) {
            throw new RuleViolation('Jam datangnya belum diisi.');
        }
        if ($row->left_at && $row->left_at <= $row->came_at) {
            throw new RuleViolation('Jam pulang harus sesudah jam datang: '.$row->hours().'.');
        }
    }

    /** "09:30" menjadi 570. */
    public static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3);
    }

    /** Sisa jatah cuti, termasuk cuti yang sudah direncanakan tahun itu. */
    public static function leaveLeft(Contact $c, int|string $year): int
    {
        return $c->leave_days - Roster::where(['contact_id' => $c->id, 'status' => 'cuti'])->whereBetween('date', ["$year-01-01", "$year-12-31"])->count();
    }

    /** @return array<int, array<string, int>> karyawan => keadaan => jumlah hari, ditambah "menit" kerja dan berapa kali "telat", untuk satu bulan */
    public static function month(string $ym, ?int $contactId = null): array
    {
        $rows = Roster::whereBetween('date', ["$ym-01", Carbon::parse("$ym-01")->endOfMonth()->toDateString()])->when($contactId, fn ($q) => $q->where('contact_id', $contactId))->get();

        return $rows->groupBy('contact_id')->map(fn ($list) => $list->countBy('status')->all() + ['menit' => $list->sum->worked(), 'telat' => $list->filter(fn ($x) => $x->late() > 0)->count()])->all();
    }

    /** Tanggal yang sah dari alamat halaman atau isian; null bila bukan tanggal. */
    public static function day(?string $s): ?Carbon
    {
        return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $s ?? '', $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? Carbon::parse($s) : null;
    }

    /** Jadwal contoh: sejak awal bulan lalu sampai dua minggu ke depan. Yang paruh waktu baru mulai bulan ini. */
    public static function demo(): void
    {
        $stores = Store::orderBy('id')->get()->all();
        foreach ([['09:00', '17:00'], ['10:00', '18:00'], ['10:00', '18:00']] as $i => [$a, $b]) {
            $stores[$i]->update(['starts' => $a, 'ends' => $b]);
        }
        // Senin sampai Minggu: nomor toko, null = libur. Lalu jam khusus dan hari-hari tidak masuk (dihitung dari hari ini).
        $plans = [
            'Rina Wulandari' => [[null, 0, 0, 0, 0, 0, 0], null, [-20 => 'alpa']],
            'Dimas Saputra' => [[0, null, null, 0, 0, 0, 0], ['12:00', '18:00'], []],
            'Budi Santoso' => [[1, 1, null, 1, 1, 1, 1], null, [-15 => 'izin', -14 => 'izin']],
            'Maya Anggraini' => [[1, null, 1, 1, 1, 1, 1], ['14:00', '20:00'], []],
            'Sari Puspita' => [[0, 2, 1, 1, null, 1, 1], null, [-9 => 'sakit', -8 => 'sakit']],
            'Putri Amelia' => [[null, 1, 1, 1, 1, 1, null], ['14:00', '20:00'], [-5 => 'izin']],
            'Andi Pratama' => [[2, null, 2, 2, 2, 2, 2], null, [-25 => 'cuti', -24 => 'cuti', 1 => 'cuti', 2 => 'cuti']],
            'Rizky Ramadhan' => [[2, 2, null, null, 2, 2, 2], ['14:00', '20:00'], []],
        ];
        $clock = fn (string $time, int $shift) => today()->setTimeFromTimeString($time)->addMinutes($shift)->format('H:i');
        $rows = [];
        foreach (Contact::active('karyawan')->whereIn('name', array_keys($plans))->get() as $c) {
            [$week, $hours, $away] = $plans[$c->name];
            $from = today()->startOfMonth()->subMonths($hours ? 0 : 1);
            for ($d = $from; $d <= today()->endOfWeek(Carbon::SUNDAY)->addWeeks(2); $d = $d->copy()->addDay()) {
                $offset = (int) today()->diffInDays($d);
                $store = $week[$d->dayOfWeekIso - 1] === null ? null : $stores[$week[$d->dayOfWeekIso - 1]];
                [$a, $b] = $store ? $hours ?? [$store->starts, $store->ends] : [null, null];
                $status = ! $store ? 'libur' : ($away[$offset] ?? ($offset < 0 || ($offset === 0 && $a < '12:00') ? 'hadir' : 'jadwal'));
                // Datang beberapa menit lebih awal, sesekali terlambat. Selalu sama tiap kali dibuat.
                $n = $d->dayOfYear * 7 + $c->id * 5;
                $rows[] = ['contact_id' => $c->id, 'date' => $d->toDateString(), 'status' => $status, 'store_id' => $store?->id, 'starts' => $a, 'ends' => $b,
                    'came_at' => $status === 'hadir' ? $clock($a, $n % 13 === 0 ? 14 : -($n % 11)) : null, 'left_at' => $status === 'hadir' && $offset < 0 ? $clock($b, $n % 9) : null,
                    'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('rosters')->insert($rows);
    }
}
