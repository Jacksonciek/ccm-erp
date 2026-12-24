@extends('layouts.app')
@section('title', 'Jadwal Karyawan')
@section('content')
@php
    $year = substr($m, 0, 4);
    $jam = fn ($c) => Fmt::id(($c['menit'] ?? 0) / 60, 1);
@endphp
<div class="page">
  <div class="bar"><x-tab base="/jadwal" :list="['' => 'Jadwal', 'rekap' => 'Rekap absen']" now="rekap"/><div><select data-query="bulan" aria-label="Bulan">@foreach ($months as $x)<option value="{{ $x }}" @selected($x === $m)>{{ Fmt::month($x) }}</option>@endforeach</select></div></div>
  <section class="card"><h2>Jumlah hari, {{ Fmt::month($m) }}</h2><x-tabel :ada="$staff->isNotEmpty()" kosong="Belum ada karyawan."><x-slot:head><th>Karyawan</th><th class="n">Hadir</th><th class="n">Cuti</th><th class="n">Izin</th><th class="n">Sakit</th><th class="n">Alpa</th><th class="n opt">Belum diabsen</th><th class="n opt">Terlambat</th><th class="n opt">Jam kerja</th><th class="n">Sisa cuti<span class="opt"> {{ $year }}</span></th></x-slot:head>
    @foreach ($staff as $k)
    @php
        $c = $count[$k->id] ?? [];
        $left = App\Services\Rosters::leaveLeft($k, $year);
    @endphp
    <tr><td><b>{{ $k->name }}</b><small class="opt">{{ $k->active ? $k->detail : 'Tidak aktif lagi' }}</small><small class="hp">{{ $jam($c) }} jam{{ ($c['telat'] ?? 0) ? ", telat {$c['telat']}x" : '' }}</small></td>
      @foreach (['hadir', 'cuti', 'izin', 'sakit', 'alpa'] as $s)<td class="n {{ $s === 'alpa' && ($c[$s] ?? 0) ? 'down' : '' }}">{{ $c[$s] ?? '–' }}</td>@endforeach
      <td class="n opt">{{ $late[$k->id] ?? '–' }}</td><td class="n opt">{{ ($c['telat'] ?? 0) ? $c['telat'].' kali' : '–' }}</td><td class="n opt">{{ $jam($c) }}</td><td class="n">{{ $left }}<span class="opt"> dari {{ $k->leave_days }}</span></td></tr>
    @endforeach
  </x-tabel></section>
  <p class="hint">Jumlah ini juga muncul saat Anda membayar gaji. Jam kerja dihitung dari jam datang sampai jam pulang, termasuk istirahat. Potongan tidak dihitung otomatis; Anda yang menentukan jumlahnya.</p>
</div>
@endsection
