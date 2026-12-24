<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Roster;
use App\Models\Store;
use App\Services\Rosters;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RosterController
{
    /** Kasir juga boleh melihat jadwal, tetapi tanpa alasan orang tidak masuk. */
    public function show(Request $request)
    {
        $start = (Rosters::day($request->query('minggu')) ?? today())->startOfWeek(Carbon::MONDAY);
        $days = array_map(fn ($i) => $start->copy()->addDays($i)->toDateString(), range(0, 6));
        $rows = Roster::with('store', 'contact')->whereBetween('date', [$days[0], $days[6]])->get();
        $today = today()->toDateString();

        return view('jadwal', [
            'manage' => $request->user()->manages(), 'start' => $start, 'days' => $days, 'today' => $today,
            'staff' => Contact::where('kind', 'karyawan')->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $rows->pluck('contact_id')->unique()))->orderBy('name')->get(),
            'grid' => $rows->groupBy('contact_id')->map->keyBy('date'),
            'pending' => $rows->where('date', '<=', $today)->filter->unfinished()->countBy('date'),
            'now' => in_array($today, $days, true) ? $rows->where('date', $today)->sortBy('contact.name') : null,
            'stores' => Store::where('active', true)->orderBy('id')->get(),
        ]);
    }

    public function recap(Request $request)
    {
        $m = (string) $request->query('bulan');
        $m = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? $m : today()->format('Y-m');
        $count = Rosters::month($m);
        $months = collect([$m]);
        $first = Carbon::parse(Roster::min('date') ?? today())->startOfMonth();
        for ($d = today()->startOfMonth(), $i = 0; $d >= $first && $i < 36; $d = $d->copy()->subMonth(), $i++) {
            $months->push($d->format('Y-m'));
        }

        return view('rekap', [
            'm' => $m, 'months' => $months->unique()->sortDesc(), 'count' => $count,
            'late' => Roster::where('status', 'jadwal')->where('date', '>=', "$m-01")->where('date', '<', min(today(), Carbon::parse("$m-01")->addMonth())->toDateString())->groupBy('contact_id')->selectRaw('contact_id, count(*) as n')->pluck('n', 'contact_id'),
            'staff' => Contact::where('kind', 'karyawan')->where(fn ($q) => $q->where('active', true)->orWhereIn('id', array_keys($count)))->orderBy('name')->get(),
        ]);
    }
}
