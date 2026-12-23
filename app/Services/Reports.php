<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Entry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Menyiapkan ringkasan per bulan lalu menyerahkan perhitungannya ke Rust. */
class Reports
{
    private array $memo = [];

    public function __construct(private Engine $engine) {}

    /** @param  string  $from  bulan awal YYYY-MM; @param  string  $to  bulan akhir YYYY-MM */
    public function period(string $from, string $to): array
    {
        $today = today()->toDateString();
        $rent = (int) Contact::active('penyewa')->sum('amount');
        // Laporan disimpan sementara sampai ada transaksi baru, hari berganti, atau sewa berubah.
        $key = implode(':', ['report', @filemtime(config('ccm.engine')), $this->lastHash(), $today, $from, $to, $rent]);

        return $this->memo[$key] ??= Cache::remember($key, 86400, fn () => $this->engine->run('report', [
            'today' => $today, 'from' => $from, 'to' => $to, 'rent' => $rent,
            'rows' => $this->rows(), 'flows' => $this->flows(),
        ]));
    }

    public function thisMonth(): array
    {
        return $this->period(today()->format('Y-m'), today()->format('Y-m'));
    }

    public function project(array $params, int $months): array
    {
        return $this->engine->run('project', [
            'base' => $this->thisMonth()['base'], 'params' => (object) $params,
            'months' => $months, 'start' => today()->startOfMonth()->addMonth()->format('Y-m'),
        ]);
    }

    private function lastHash(): string
    {
        return (string) Entry::orderByDesc('id')->value('hash');
    }

    private function rows(): array
    {
        return DB::table('lines')->join('entries', 'entries.id', '=', 'lines.entry_id')
            ->selectRaw($this->month().' as ym, acc, biz, sum(d) as d, sum(c) as c')->groupBy('ym', 'acc', 'biz')->get()
            ->map(fn ($r) => [$r->ym, $r->acc, $r->biz, (int) $r->d, (int) $r->c])->all();
    }

    private function flows(): array
    {
        return DB::table('entries')->where('cash', '<>', 0)
            ->selectRaw($this->month().' as ym, flow_section, flow_label, sum(cash) as v')->groupBy('ym', 'flow_section', 'flow_label')->get()
            ->map(fn ($r) => [$r->ym, $r->flow_section, $r->flow_label, (int) $r->v])->all();
    }

    private function month(): string
    {
        return DB::getDriverName() === 'pgsql' ? "to_char(entries.date, 'YYYY-MM')" : 'substr(entries.date, 1, 7)';
    }
}
