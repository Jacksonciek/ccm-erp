<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Models\Line;
use App\Services\Engine;
use App\Services\Reports;
use App\Support\Fmt;
use Illuminate\Http\Request;

class ReportController
{
    public const TABS = ['' => 'Laba rugi', 'neraca' => 'Neraca', 'jurnal' => 'Jurnal umum', 'buku-besar' => 'Buku besar', 'neraca-saldo' => 'Neraca saldo', 'arus-kas' => 'Arus kas'];

    private const SCENARIOS = ['pesimis' => 'Pesimis', 'dasar' => 'Dasar', 'optimis' => 'Optimis'];

    public function show(Request $request, Reports $reports, Engine $engine, ?string $tab = null)
    {
        $now = today()->format('Y-m');
        $p = (string) $request->query('periode', $now);
        [$from, $to, $label] = match (true) {
            $p === 'semua' => ['0000-01', $now, 'Semua sampai '.Fmt::date(today()->toDateString())],
            (bool) preg_match('/^\d{4}$/', $p) => ["$p-01", min("$p-12", $now), "Tahun $p"],
            (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) && $p <= $now => [$p, $p, Fmt::month($p)],
            default => [$now, $now, Fmt::month($now)],
        };
        $r = $reports->period($from, $to);
        $months = collect($r['months'])->pluck('ym')->push($now)->unique()->sortDesc()->values();
        $data = ['tab' => $tab ?? '', 'p' => $p, 'r' => $r, 'label' => $label, 'months' => $months, 'accounts' => $engine->accounts(),
            'until' => $to === $now ? today()->toDateString() : today()->parse("$to-01")->endOfMonth()->toDateString()];
        $range = ["$from-01", "$to-31"];

        if ($tab === 'jurnal') {
            $data['list'] = Entry::with('lines', 'reversal')->whereBetween('date', $range)->orderByDesc('date')->orderByDesc('id')->paginate(60)->withQueryString();
            $data['sum'] = Line::whereHas('entry', fn ($q) => $q->whereBetween('date', $range))->selectRaw('coalesce(sum(d), 0) as d, coalesce(sum(c), 0) as c')->first();
        }
        if ($tab === 'buku-besar') {
            $code = array_key_exists((string) $request->query('akun'), $data['accounts']) ? $request->query('akun') : '1-1100';
            $sign = in_array($data['accounts'][$code]['type'], ['aset', 'hpp', 'beban'], true) ? 1 : -1;
            $trial = array_column($r['trial'], null, 'code')[$code] ?? ['open' => 0, 'd' => 0, 'c' => 0, 'close' => 0];
            $lines = Line::with('entry')->join('entries', 'entries.id', '=', 'lines.entry_id')->where('acc', $code)->whereBetween('entries.date', $range)
                ->orderBy('entries.date')->orderBy('lines.id')->select('lines.*')->limit(2000)->get();
            $balance = $sign * $trial['open'];
            foreach ($lines as $l) {
                $l->balance = $balance += $sign * ($l->d - $l->c);
            }
            $data += compact('code', 'sign', 'trial', 'lines');
        }

        return view('laporan', $data);
    }

    public function projection()
    {
        return view('proyeksi', ['scenarios' => self::SCENARIOS]);
    }

    /** Dipanggil tiap kali penggeser asumsi digerakkan. Hitungannya di Rust, tampilannya di Blade. */
    public function calculate(Request $request, Reports $reports)
    {
        $v = $request->validate(['volume' => 'required|integer|between:-100,100', 'growth' => 'required|integer|between:-20,20', 'cost' => 'required|integer|between:-50,100', 'fixed' => 'required|integer|between:-50,100', 'bulan' => 'required|in:3,6,12', 'skenario' => 'required|string|max:10']);
        $n = (int) $v['bulan'];
        $r = $reports->thisMonth();
        $p = $reports->project(array_map('floatval', array_intersect_key($v, ['volume' => 1, 'growth' => 1, 'cost' => 1, 'fixed' => 1])), $n);
        $now = today()->format('Y-m');
        // Bulan berjalan belum selesai, jadi dipakai perkiraan sampai akhir bulan.
        $history = collect($r['months'])->where('ym', '<', $now)->take(-($n > 6 ? 6 : 4))->push($r['estimate'])->values();

        return response()->json([
            'presets' => array_column($p['scenarios'], 'params', 'key'),
            'html' => view('partials.proyeksi', ['p' => $p['chosen'], 'n' => $n, 'base' => $r['base']])->render(),
            'chart' => [
                'name' => self::SCENARIOS[$v['skenario']] ?? 'Anda',
                'history' => $history->map(fn ($m) => ['ym' => Fmt::month($m['ym']), 'short' => Fmt::month($m['ym'], 'M'), 'net' => $m['net'], 'estimate' => $m['ym'] === $now]),
                'chosen' => array_map(fn ($m) => ['ym' => Fmt::month($m['ym']), 'short' => Fmt::month($m['ym'], 'M'), 'net' => $m['net']], $p['chosen']['rows']),
                'others' => collect($p['scenarios'])->where('key', '<>', $v['skenario'])->map(fn ($s) => ['label' => $s['label'], 'net' => array_column($s['projection']['rows'], 'net')])->values(),
            ],
        ]);
    }

    public function worst(Request $request, Reports $reports)
    {
        $n = in_array((int) $request->query('bulan'), [3, 6, 12], true) ? (int) $request->query('bulan') : 6;

        return view('terburuk', ['n' => $n, 'p' => $reports->project([], $n), 'base' => $reports->thisMonth()['base']]);
    }
}
