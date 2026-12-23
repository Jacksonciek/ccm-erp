<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Models\Line;
use App\Models\Move;
use App\Services\Alerts;
use App\Services\Engine;
use App\Services\Ledger;
use App\Services\Reports;
use App\Support\Fmt;
use Illuminate\Http\Request;

class PageController
{
    public function home(Reports $reports)
    {
        $r = $reports->thisMonth();
        $ym = today()->format('Y-m');
        $known = array_column($r['months'], null, 'ym');
        $empty = ['revenue' => 0, 'hpp' => 0, 'beban' => 0, 'net' => 0];
        $cols = [];
        foreach (range(-3, 2) as $i) {
            $m = today()->startOfMonth()->addMonths($i)->format('Y-m');
            $v = $i < 0 ? ($known[$m] ?? $empty) : ($i === 0 ? $r['estimate'] : ['beban' => $r['next'][$i - 1]['fixed']] + $r['next'][$i - 1]);
            $cols[] = ['ym' => $m, 'i' => $i] + $v;
        }
        $staff = Contact::active('karyawan')->get();

        return view('beranda', [
            'r' => $r, 'cols' => $cols, 'wave' => self::wave(array_column($cols, 'net')), 'tenants' => Contact::active('penyewa')->count(),
            'unpaid' => $staff->reject(fn ($k) => Ledger::periodTaken('gaji', $k->id, $ym))->count(),
        ]);
    }

    /** Titik-titik laba menjadi garis lengkung pada kanvas 835 × 230. */
    private static function wave(array $net): array
    {
        [$max, $min] = [max($net), min($net)];
        $points = [];
        foreach ($net as $k => $v) {
            $points[] = [($k + .5) / 6 * 835, $max === $min ? 90 : 24 + ($max - $v) / ($max - $min) * 118];
        }
        $all = [[0, $points[0][1] + 10], ...$points, [835, end($points)[1] + 6]];
        $join = function (array $list) {
            $d = "M{$list[0][0]},{$list[0][1]}";
            for ($i = 1; $i < count($list); $i++) {
                [$a, $b, $mid] = [$list[$i - 1], $list[$i], ($list[$i - 1][0] + $list[$i][0]) / 2];
                $d .= "C$mid,{$a[1]} $mid,{$b[1]} {$b[0]},{$b[1]}";
            }

            return $d;
        };

        return ['actual' => $join(array_slice($all, 0, 4)), 'plan' => $join(array_slice($all, 3)), 'area' => $join($all).'L835,230L0,230Z'];
    }

    public function stock(?string $tab = null)
    {
        $kind = $tab ?? 'mainan';
        $all = Item::with('recipe.item')->active()->get();

        return view('stok', ['kind' => $kind, 'items' => $all->where('kind', $kind), 'low' => $all->filter->isLow()->count(),
            'toys' => $all->where('kind', 'mainan')->sum('value'), 'food' => $all->where('kind', 'bahan')->sum('value')]);
    }

    public function purchases(Ledger $ledger)
    {
        $live = Entry::live()->where('kind', 'beli')->where('date', 'like', today()->format('Y-m').'%');

        return view('beli', [
            'debts' => $ledger->outstanding('2-1100'), 'transit' => $ledger->outstanding('1-1500'), 'people' => Contact::all()->keyBy('id'),
            'month' => Line::whereIn('entry_id', $live->select('id'))->sum('c'),
            'list' => Entry::with('lines', 'contact', 'reversal')->where('kind', 'beli')->whereNull('reversal_of')->orderByDesc('date')->orderByDesc('id')->paginate(30),
            'origins' => Entry::where('kind', 'beli')->findMany(array_column([...$ledger->outstanding('2-1100'), ...$ledger->outstanding('1-1500')], 'entry_id'))->keyBy('id'),
        ]);
    }

    public function operations(Request $request, Ledger $ledger, Reports $reports, ?string $tab = null)
    {
        $m = (string) $request->query('bulan');
        $m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : today()->format('Y-m');
        $r = $reports->thisMonth();
        $months = collect($r['months'])->pluck('ym')->push(today()->format('Y-m'), $m)->unique()->sortDesc()->take(36);
        $data = ['tab' => $tab, 'm' => $m, 'months' => $months, 'acc' => $r['sheet']['acc']];

        return match ($tab) {
            'gaji' => view('gaji', $data + [
                'staff' => Contact::active('karyawan')->get(),
                'paid' => Entry::live()->with('lines')->where(['kind' => 'gaji', 'period' => $m])->get()->keyBy('contact_id'),
            ]),
            'kas' => view('kas', $data + ['list' => Entry::with('lines', 'reversal')->whereIn('kind', ['kas', 'shift'])->where('date', 'like', "$m%")->orderByDesc('date')->orderByDesc('id')->paginate(50)->withQueryString()]),
            default => view('sewa', $data + [
                'tenants' => Contact::active('penyewa')->get(), 'people' => Contact::all()->keyBy('id'),
                'due' => $due = $ledger->outstanding('1-1300'), 'deposits' => $ledger->outstanding('2-1200'),
                'bills' => Entry::live()->where(['kind' => 'sewa', 'period' => $m])->get()->keyBy('contact_id'),
                'origins' => Entry::findMany(array_column($due, 'entry_id'))->keyBy('id'),
            ]),
        };
    }

    public function item(Item $item)
    {
        $moves = Move::with('entry')->where('item_id', $item->id)->orderByDesc('id')->limit(40)->get();
        $left = $item->qty;
        foreach ($moves as $m) {
            $m->left = $left;
            $left -= $m->qty;
        }

        return view('dialog.barang', ['i' => $item->load('recipe.item'), 'moves' => $moves, 'count' => Move::where('item_id', $item->id)->count()]);
    }

    public function entry(Entry $entry)
    {
        return view('dialog.transaksi', ['e' => $entry->load('lines', 'moves.item', 'user', 'reversal'), 'engine' => app(Engine::class),
            'left' => array_sum(array_column($entry->details(), 'qty')) - array_sum($entry->done()),
            'children' => Entry::where('parent_id', $entry->id)->orWhere('reversal_of', $entry->id)->get()]);
    }

    public function alerts(Request $request, Alerts $alerts)
    {
        return view('dialog.pemberitahuan', ['list' => $alerts->list($request->user())]);
    }

    public function search(Request $request)
    {
        $q = mb_substr(trim((string) $request->query('q')), 0, 60);
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
        $match = fn ($query, $col) => $query->whereRaw("lower($col) like ? escape '\\'", [$like]);
        $found = [];
        if (mb_strlen($q) >= 2 && $request->user()->manages()) {
            foreach (Item::where('active', true)->where(fn ($w) => $match($w, 'name')->orWhereRaw("lower(sku) like ? escape '\\'", [$like]))->limit(6)->get() as $i) {
                $found[] = ["/barang/$i->id", 'box', $i->name];
            }
            foreach ($match(Contact::where('active', true), 'name')->limit(4)->get() as $c) {
                $found[] = ["/isian/kontak?id=$c->id", 'door', $c->name];
            }
            $number = preg_match('/^[a-z]{2}-?0*(\d+)$/i', $q, $n) ? (int) $n[1] : 0;
            foreach ($match(Entry::query(), 'memo')->orWhere('id', $number)->orderByDesc('id')->limit(8)->get() as $e) {
                $found[] = ["/transaksi/$e->id", 'book', $e->number()." $e->memo, ".Fmt::date($e->date)];
            }
        }

        return view('dialog.cari', ['q' => $q, 'found' => $found, 'partial' => $request->has('q')]);
    }
}
