<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Support\Fmt;
use Illuminate\Support\Carbon;

/** Hal-hal yang perlu ditindaklanjuti, dari yang paling gawat. */
class Alerts
{
    private ?array $list = null;

    public function __construct(private Ledger $ledger, private Reports $reports, private Guardian $guardian) {}

    /** @return list<array{string, string}> pesan dan alamat tujuannya */
    public function list(User $user): array
    {
        return $this->list ??= $user->manages() ? [...$this->danger($user), ...$this->staff(), ...$this->stock(), ...$this->due()] : $this->stock();
    }

    private function danger(User $user): array
    {
        $out = [];
        $check = Guardian::status();
        if ($check && ! $check['ok']) {
            $out[] = ['Pemeriksaan pembukuan menemukan masalah. Hentikan pencatatan dan periksa sekarang.', '/pengaturan'];
        }
        if ($user->isOwner() && ! config('ccm.demo')) {
            $last = $this->guardian->backups()[0]['at'] ?? null;
            if (! $last || $last < now()->subDays(2)->timestamp) {
                $out[] = ['Data belum dicadangkan dalam 2 hari terakhir', '/pengaturan'];
            }
        }
        $base = $this->reports->thisMonth()['base'];
        $monthly = $base['fixed'] - $base['depreciation'];
        if ($monthly > 0 && $base['cash'] < $monthly) {
            $out[] = ['Kas dan bank '.Fmt::jt($base['cash']).' tidak cukup untuk biaya satu bulan ('.Fmt::jt($monthly).')', '/proyeksi/terburuk'];
        }
        foreach (Shift::with('user')->whereNull('closed_at')->where('opened_at', '<', now()->subHours(18))->get() as $s) {
            $out[] = ["Shift {$s->user->name} belum ditutup sejak ".$s->opened_at->translatedFormat('j M'), '/pengaturan'];
        }

        return $out;
    }

    private function staff(): array
    {
        $out = [];
        $late = Roster::where('status', 'jadwal')->where('date', '<', today()->toDateString());
        if ($n = $late->count()) {
            $out[] = ["Absen belum diisi: $n jadwal sejak ".Fmt::date($since = $late->min('date'), 'j M'), "/jadwal?minggu=$since"];
        }
        $open = Roster::where('status', 'hadir')->whereNotNull('came_at')->whereNull('left_at')->where('date', '<', today()->toDateString());
        if ($n = $open->count()) {
            $out[] = ["Jam pulang belum diisi: $n orang sejak ".Fmt::date($since = $open->min('date'), 'j M'), "/jadwal?minggu=$since"];
        }
        $tomorrow = today()->addDay()->toDateString();
        $rows = Roster::where('date', $tomorrow)->get();
        // Hanya bila jadwal besok memang sudah disusun; kalau belum, semua toko pasti kosong.
        foreach ($rows->isEmpty() ? [] : Store::where('active', true)->whereNotIn('id', $rows->where('status', 'jadwal')->pluck('store_id'))->orderBy('id')->get() as $s) {
            $out[] = ["Besok belum ada yang jaga di $s->name", "/jadwal?minggu=$tomorrow"];
        }

        return $out;
    }

    private function stock(): array
    {
        $out = [];
        foreach (Item::with('recipe.item')->active()->get() as $i) {
            $url = '/stok'.['mainan' => '', 'bahan' => '/bahan', 'menu' => '/menu'][$i->kind];
            if ($i->isLow()) {
                $out[] = ["$i->name: sisa ".Fmt::qty($i->qty)." $i->uom, minimum ".Fmt::qty($i->min), $url];
            }
            if ($i->kind !== 'bahan' && $i->cost() >= $i->price && auth()->user()?->manages()) {
                $out[] = ["$i->name dijual ".Fmt::rp($i->price).', padahal modalnya '.Fmt::rp($i->cost()), $url];
            }
        }

        return $out;
    }

    private function due(): array
    {
        $out = [];
        $people = Contact::all()->keyBy('id');
        $entries = Entry::findMany(array_column($open = $this->ledger->outstanding(), 'entry_id'))->keyBy('id');
        foreach ($open as $o) {
            $name = $people[$o['contact_id']]->name ?? 'Jurnal manual';
            $since = $entries[$o['entry_id']]->date;
            $days = (int) Carbon::parse($since)->diffInDays(today());
            $line = match ($o['account']) {
                '1-1300' => ["$name: sewa belum lunas ".Fmt::rp($o['amount'])." ($days hari)", '/operasional'],
                '2-1100' => ["$name: utang ".Fmt::rp($o['amount'])." ($days hari)", '/beli'],
                '1-1500' => $days > 30 ? ["$name: kiriman ".Fmt::rp($o['amount'])." belum datang setelah $days hari", '/beli'] : null,
                default => null,
            };
            if ($line) {
                $out[] = $line;
            }
        }
        $ym = today()->format('Y-m');
        foreach ($people->where('active', true) as $c) {
            if ($c->kind === 'penyewa' && ! Ledger::periodTaken('sewa', $c->id, $ym)) {
                $out[] = ["$c->name: sewa ".Fmt::month($ym).' belum ditagih', '/operasional'];
            }
            if ($c->kind === 'karyawan' && today()->day >= 25 && ! Ledger::periodTaken('gaji', $c->id, $ym)) {
                $out[] = ["$c->name: gaji ".Fmt::month($ym).' belum dibayar', '/operasional/gaji'];
            }
        }

        return $out;
    }
}
