<?php

namespace App\Forms;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Roster;
use App\Models\Store;
use App\Models\User;
use App\Services\Rosters;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RosterForms
{
    private const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    /** Pola tujuh hari yang diulang sampai tanggal tertentu. */
    public function susun(Request $r, User $u): Form
    {
        $c = $r->integer('id') ? Contact::active('karyawan')->findOrFail($r->integer('id')) : null;
        $from = max(Rosters::day($r->query('minggu')) ?? today(), today());
        // Pola awal diambil dari jadwal terbaru orang itu.
        $last = $c ? Roster::where('contact_id', $c->id)->whereIn('status', ['jadwal', 'hadir', 'libur'])->orderByDesc('date')->limit(21)->get()->unique(fn ($x) => Carbon::parse($x->date)->dayOfWeekIso)->keyBy(fn ($x) => Carbon::parse($x->date)->dayOfWeekIso) : collect();
        $places = ['libur' => 'Libur'] + $this->stores();
        $hours = $c ? Roster::with('store')->where('contact_id', $c->id)->whereIn('status', ['jadwal', 'hadir'])->orderByDesc('date')->first() : null;
        $own = $hours && [$hours->starts, $hours->ends] !== [$hours->store->starts, $hours->store->ends]; // jamnya berbeda dari jam toko

        return (new Form($c ? "Jadwal $c->name" : 'Susun jadwal', [
            $c ? null : ['name' => 'contact_id', 'label' => 'Karyawan', 'type' => 'select', 'full' => true, 'options' => Contact::active('karyawan')->pluck('name', 'id')->all()],
            ['name' => 'from', 'label' => 'Mulai', 'type' => 'date', 'future' => true, 'value' => $from->toDateString()],
            ['name' => 'to', 'label' => 'Sampai', 'type' => 'date', 'future' => true, 'value' => $from->copy()->addWeeks(4)->endOfWeek(Carbon::SUNDAY)->toDateString()],
            ['name' => 'starts', 'label' => 'Jam masuk', 'type' => 'time', 'optional' => true, 'value' => $own ? $hours->starts : null, 'hint' => 'Kosongkan bila sama dengan jam toko.'],
            ['name' => 'ends', 'label' => 'Jam pulang', 'type' => 'time', 'optional' => true, 'value' => $own ? $hours->ends : null],
            ...array_map(fn ($name, $i) => ['name' => "d$i", 'label' => $name, 'type' => 'select', 'options' => $places,
                'value' => $last->has($i) ? ($last[$i]->store_id && isset($places[$last[$i]->store_id]) ? $last[$i]->store_id : 'libur') : ($i === 7 ? 'libur' : array_key_last($places))], self::DAYS, range(1, 7)),
        ], function (array $v) use ($c) {
            $c ??= Contact::active('karyawan')->findOrFail($v['contact_id']);
            $dates = $this->range($v['from'], $v['to']);
            $kept = Roster::where('contact_id', $c->id)->whereIn('date', $dates)->whereNotIn('status', ['jadwal', 'libur'])->pluck('date')->all();
            $groups = [];
            foreach (array_diff($dates, $kept) as $d) {
                $groups[$v['d'.Carbon::parse($d)->dayOfWeekIso]][] = $d;
            }
            DB::transaction(function () use ($c, $groups, $v) {
                foreach ($groups as $place => $list) {
                    $store = $place === 'libur' ? null : Store::find($place);
                    Rosters::put($c, $list, $store ? 'jadwal' : 'libur', $store?->id, time: ['starts' => $v['starts'] ?? $store?->starts, 'ends' => $v['ends'] ?? $store?->ends]);
                }
                AuditLog::note('Susun jadwal', "$c->name, ".Fmt::date($v['from']).' sampai '.Fmt::date($v['to']));
            }, attempts: 3);

            return "Jadwal $c->name disimpan".($kept ? '. '.count($kept).' hari yang sudah berisi absen, cuti, izin, atau sakit tidak diubah.' : '');
        }))->with(intro: 'Pilih toko untuk tiap hari. Pola ini diulang tiap minggu sampai tanggal terakhir.', submit: 'Simpan jadwal');
    }

    public function cuti(Request $r, User $u): Form
    {
        $kinds = ['cuti' => 'Cuti (mengurangi jatah)', 'izin' => 'Izin', 'sakit' => 'Sakit'];
        $staff = Contact::active('karyawan')->get();

        return (new Form('Catat cuti, izin, atau sakit', [
            ['name' => 'contact_id', 'label' => 'Karyawan', 'type' => 'select', 'options' => $staff->mapWithKeys(fn ($c) => [$c->id => "$c->name (sisa cuti ".Rosters::leaveLeft($c, today()->year).' hari)'])->all()],
            ['name' => 'status', 'label' => 'Jenis', 'type' => 'select', 'options' => $kinds],
            ['name' => 'from', 'label' => 'Mulai', 'type' => 'date', 'future' => true, 'value' => today()->toDateString()],
            ['name' => 'to', 'label' => 'Sampai', 'type' => 'date', 'future' => true, 'value' => today()->toDateString()],
            ['name' => 'note', 'label' => 'Keterangan (opsional)', 'optional' => true, 'full' => true, 'placeholder' => 'Contoh: acara keluarga'],
        ], function (array $v) {
            $c = Contact::active('karyawan')->findOrFail($v['contact_id']);
            $rows = Roster::where('contact_id', $c->id)->whereIn('date', $dates = $this->range($v['from'], $v['to']))->pluck('status', 'date');
            if ($came = $rows->search('hadir')) {
                throw new RuleViolation("$c->name sudah tercatat hadir pada ".Fmt::date($came).'. Ubah dulu absennya bila salah.');
            }
            $dates = array_values(array_filter($dates, fn ($d) => ($rows[$d] ?? '') !== 'libur'));
            if (! $dates) {
                throw new RuleViolation('Semua tanggal itu memang hari liburnya.');
            }
            DB::transaction(function () use ($c, $dates, $v) {
                Rosters::put($c, $dates, $v['status'], note: $v['note']);
                AuditLog::note('Catat '.$v['status'], "$c->name, ".Fmt::date($v['from']).' sampai '.Fmt::date($v['to']).', '.count($dates).' hari'.($v['note'] ? ". {$v['note']}" : ''));
            }, attempts: 3);

            return Roster::STATUS[$v['status']]." $c->name ".count($dates).' hari disimpan';
        }))->with(intro: 'Hari yang sudah dijadwalkan libur tidak ikut dihitung.');
    }

    /** Absen semua orang yang dijadwalkan pada satu tanggal. */
    public function absen(Request $r, User $u): Form
    {
        $day = Rosters::day($r->query('tanggal')) ?? today();
        abort_if($day > today(), 404, 'Absen baru bisa diisi pada harinya.');
        $date = $day->toDateString();
        $rows = Roster::with('contact', 'store')->where('date', $date)->whereIn('status', ['jadwal', 'hadir', 'sakit', 'izin', 'alpa'])->get()->sortBy('contact.name');
        abort_if($rows->isEmpty(), 404, 'Belum ada yang dijadwalkan pada tanggal itu.');
        // Yang giliran masuknya masih lebih dari setengah jam lagi jangan langsung dianggap hadir.
        $due = fn ($x) => $date < today()->toDateString() || Rosters::minutes($x->starts) <= now()->hour * 60 + now()->minute + 30;
        $options = ['hadir' => 'Hadir', 'sakit' => 'Sakit', 'izin' => 'Izin', 'alpa' => 'Alpa (tanpa kabar)', 'jadwal' => 'Belum diabsen'];

        return (new Form('Absen '.Fmt::date($date, 'l, j F'), $rows->flatMap(fn ($x) => [
            ['name' => "k$x->contact_id", 'label' => $x->contact->name.($x->store ? " · {$x->store->name} ".$x->hours(false) : ''), 'type' => 'select', 'options' => $options, 'value' => $x->status === 'jadwal' && $due($x) ? 'hadir' : $x->status],
            ['name' => "a$x->contact_id", 'label' => 'Datang', 'type' => 'time', 'optional' => true, 'value' => $x->came_at ?? $x->starts],
            // Jam pulang baru diisikan setelah lewat waktunya.
            ['name' => "b$x->contact_id", 'label' => 'Pulang', 'type' => 'time', 'optional' => true, 'value' => $x->left_at ?? ($date < today()->toDateString() || now()->format('H:i') >= $x->ends ? $x->ends : null)],
        ])->all(),
            function (array $v) use ($rows, $date) {
                DB::transaction(function () use ($v, $rows, $date) {
                    $changed = [];
                    foreach ($rows as $x) {
                        $new = $v["k$x->contact_id"];
                        $time = $new === 'hadir' ? ['came_at' => $v["a$x->contact_id"], 'left_at' => $v["b$x->contact_id"]] : ['came_at' => null, 'left_at' => null];
                        if ([$new, ...array_values($time)] !== [$x->status, $x->came_at, $x->left_at]) {
                            Rosters::put($x->contact, [$date], $new, $x->store_id, $x->note, $time);
                            $changed[] = "{$x->contact->name}: ".$x->text().' menjadi '.$x->fresh('store')->text();
                        }
                    }
                    if ($changed) {
                        AuditLog::note('Isi absen', Fmt::date($date).'. '.implode(', ', $changed));
                    }
                }, attempts: 3);

                return 'Absen '.Fmt::date($date, 'j F').' disimpan';
            }))->with(wide: true, grid: 'padat', submit: 'Simpan absen', intro: 'Yang sudah waktunya masuk diisi "Hadir" dengan jam menurut jadwal. Ubah yang berbeda. Jam pulang bisa diisi nanti.');
    }

    /** Satu orang, satu tanggal. */
    public function hari(Request $r, User $u): Form
    {
        $c = Contact::where('kind', 'karyawan')->findOrFail($r->integer('id'));
        $day = Rosters::day($r->query('tanggal')) ?? abort(404);
        $date = $day->toDateString();
        $row = Roster::with('store')->firstWhere(['contact_id' => $c->id, 'date' => $date]);
        $options = array_replace(Roster::STATUS, ['alpa' => 'Alpa (tanpa kabar)']) + ($row ? ['kosong' => 'Kosongkan'] : []);
        if ($day > today()) {
            unset($options['hadir'], $options['alpa']);
        }
        $usual = $row ? $row->store_id : Roster::where('contact_id', $c->id)->whereNotNull('store_id')->orderByDesc('date')->value('store_id');

        return (new Form($c->name, [
            ['name' => 'status', 'label' => 'Keadaan', 'type' => 'select', 'options' => $options, 'value' => $row->status ?? 'jadwal'],
            ['name' => 'store_id', 'label' => 'Toko', 'type' => 'select', 'optional' => true, 'options' => ['' => 'Tidak di toko'] + $this->stores($row?->store), 'value' => $usual],
            ['name' => 'starts', 'label' => 'Jam masuk menurut jadwal', 'type' => 'time', 'optional' => true, 'value' => $row?->starts, 'hint' => 'Kosongkan bila sama dengan jam toko.'],
            ['name' => 'ends', 'label' => 'Jam pulang menurut jadwal', 'type' => 'time', 'optional' => true, 'value' => $row?->ends],
            $day > today() ? null : ['name' => 'came_at', 'label' => 'Datang sebenarnya', 'type' => 'time', 'optional' => true, 'value' => $row?->came_at, 'hint' => 'Hanya dipakai bila hadir.'],
            $day > today() ? null : ['name' => 'left_at', 'label' => 'Pulang sebenarnya', 'type' => 'time', 'optional' => true, 'value' => $row?->left_at],
            ['name' => 'note', 'label' => 'Keterangan (opsional)', 'optional' => true, 'full' => true, 'value' => $row?->note],
        ], function (array $v) use ($c, $row, $date) {
            DB::transaction(function () use ($c, $row, $date, $v) {
                if ($v['status'] === 'kosong') {
                    $row->delete();
                } else {
                    Rosters::put($c, [$date], $v['status'], $v['store_id'], $v['note'], $v);
                }
                $now = Roster::with('store')->firstWhere(['contact_id' => $c->id, 'date' => $date]);
                AuditLog::note('Ubah jadwal', "$c->name, ".Fmt::date($date).': '.($row?->text() ?? 'kosong').' menjadi '.($now?->text() ?? 'kosong'));
            }, attempts: 3);

            return "Jadwal $c->name ".Fmt::date($date, 'j F').' disimpan';
        }))->with(intro: Fmt::date($date, 'l, j F Y'));
    }

    public function toko(Request $r, User $u): Form
    {
        $s = $r->integer('id') ? Store::findOrFail($r->integer('id')) : null;

        return new Form($s ? "Ubah $s->name" : 'Tambah toko', [
            ['name' => 'name', 'label' => 'Nama toko', 'full' => ! $s, 'value' => $s?->name, 'placeholder' => 'Contoh: Edu Creative Cabang 2'],
            ['name' => 'starts', 'label' => 'Jam masuk karyawan', 'type' => 'time', 'value' => $s->starts ?? '09:00'],
            ['name' => 'ends', 'label' => 'Jam pulang karyawan', 'type' => 'time', 'value' => $s->ends ?? '17:00', 'hint' => 'Dipakai untuk jadwal yang disusun sesudah ini.'],
            $s ? ['name' => 'active', 'label' => 'Status', 'type' => 'select', 'options' => ['1' => 'Buka', '0' => 'Tidak dipakai lagi'], 'value' => (string) (int) $s->active] : null,
        ], function (array $v) use ($s) {
            $twin = Store::whereRaw('lower(name) = ?', [mb_strtolower($v['name'])])->first();
            if ($twin && $twin->id !== $s?->id) {
                throw new RuleViolation("Toko $twin->name sudah ada".($twin->active ? '.' : ', tetapi sudah tidak dipakai. Pakai nama lain.'));
            }
            if ($s && $v['active'] === 0 && $next = Roster::where(['store_id' => $s->id, 'status' => 'jadwal'])->where('date', '>=', today()->toDateString())->min('date')) {
                throw new RuleViolation("Masih ada yang dijadwalkan di $s->name mulai ".Fmt::date($next).'. Pindahkan dulu jadwalnya.');
            }
            if ($v['ends'] <= $v['starts']) {
                throw new RuleViolation('Jam pulang harus sesudah jam masuk.');
            }
            $before = $s?->name;
            $store = $s ?? new Store;
            $store->fill(['name' => $v['name'], 'starts' => $v['starts'], 'ends' => $v['ends'], 'active' => ($v['active'] ?? 1) === 1])->save();
            AuditLog::note($s ? 'Ubah toko' : 'Tambah toko', ($before && $before !== $store->name ? "$before menjadi " : '')."$store->name, jam $store->starts sampai $store->ends".($store->active ? '' : ', tidak dipakai lagi'));

            return "$store->name disimpan";
        });
    }

    /** @return array<int, string> */
    private function stores(?Store $also = null): array
    {
        return Store::where('active', true)->when($also, fn ($q) => $q->orWhere('id', $also->id))->orderBy('id')->pluck('name', 'id')->all();
    }

    /** @return list<string> semua tanggal di antara keduanya, termasuk ujungnya */
    private function range(string $from, string $to): array
    {
        $a = Rosters::day($from) ?? throw new RuleViolation('Tanggal mulai tidak valid.');
        $b = Rosters::day($to) ?? throw new RuleViolation('Tanggal akhir tidak valid.');
        if ($b < $a) {
            throw new RuleViolation('Tanggal akhir harus sesudah tanggal mulai.');
        }
        if ($a->diffInDays($b) > 183) {
            throw new RuleViolation('Paling lama 6 bulan sekali simpan.');
        }

        return array_map(fn ($i) => $a->copy()->addDays($i)->toDateString(), range(0, (int) $a->diffInDays($b)));
    }
}
