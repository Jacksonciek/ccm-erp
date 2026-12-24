@extends('layouts.app')
@section('title', 'Jadwal Karyawan')
@section('content')
@php
    use App\Models\Roster;
    $end = $start->copy()->addDays(6);
    $go = fn ($n) => '/jadwal?minggu='.$start->copy()->addWeeks($n)->toDateString();
@endphp
<div class="page">
  <div class="bar">@if ($manage)<x-tab base="/jadwal" :list="['' => 'Jadwal', 'rekap' => 'Rekap absen']"/>
    <div class="lebar"><button class="btn" data-dialog="/isian/cuti">Cuti, izin & sakit</button>@if ($now?->whereIn('status', ['jadwal', 'hadir', 'sakit', 'izin', 'alpa'])->isNotEmpty())<button class="btn" data-dialog="/isian/absen?tanggal={{ $today }}"><x-ikon n="check"/>Absen hari ini</button>@endif<button class="btn main" data-dialog="/isian/susun?minggu={{ $days[0] }}"><x-ikon n="plus"/>Susun jadwal</button></div>@endif</div>
  @if ($now)
  <div class="shops">
    @foreach ($stores as $s)
    @php
        $here = $now->filter(fn ($x) => $x->working() && $x->store_id === $s->id);
    @endphp
    <section class="card"><div class="bar"><h2>@if ($manage)<button class="link" data-dialog="/isian/toko?id={{ $s->id }}">{{ $s->name }}</button>@else{{ $s->name }}@endif</h2><span class="muted">Hari ini</span></div>
      @forelse ($here as $x)<p class="bar"><span>{{ $x->contact->name }}<small>{{ $x->hours($manage) }}</small></span>@if ($manage && $x->late())<x-tanda :ok="false">Terlambat {{ $x->late() }} mnt</x-tanda>@elseif ($x->status === 'hadir')<x-tanda :ok="true">Hadir</x-tanda>@else<span class="muted">Belum diabsen</span>@endif</p>@empty<p><x-tanda :ok="false">Belum ada yang jaga</x-tanda></p>@endforelse</section>
    @endforeach
    <section class="card"><div class="bar"><h2>Tidak masuk</h2><span class="muted">Hari ini</span></div>
      @forelse ($now->reject->working() as $x)<p class="bar"><span>{{ $x->contact->name }}</span>@if ($manage)<span class="muted">{{ Roster::STATUS[$x->status] }}</span>@endif</p>@empty<p class="muted">Semua masuk.</p>@endforelse</section>
  </div>
  @endif
  <section class="card">
    <div class="bar"><h2>{{ $start->translatedFormat($start->year === $end->year ? 'j M' : 'j M Y') }} sampai {{ $end->translatedFormat('j M Y') }}</h2>
      <div>@unless ($now)<a class="btn sm" href="/jadwal">Minggu ini</a>@endunless<a class="btn sm" href="{{ $go(-1) }}" aria-label="Minggu sebelumnya"><x-ikon n="left"/></a><a class="btn sm" href="{{ $go(1) }}" aria-label="Minggu berikutnya"><x-ikon n="right"/></a></div></div>
    @if ($staff->isEmpty())
    <p class="empty">Belum ada karyawan.@if ($manage) <button class="link" data-dialog="/isian/kontak?jenis=karyawan">Tambah karyawan</button>@endif</p>
    @else
    <table class="week"><thead><tr><th>Karyawan</th>
      @foreach ($days as $d)<th class="{{ $d === $today ? 'now' : '' }}">{{ Fmt::date($d, 'D j') }}@if ($manage && $d < $today && ($n = $pending[$d] ?? 0))<button class="link" data-dialog="/isian/absen?tanggal={{ $d }}">Isi absen</button>@endif</th>@endforeach</tr></thead><tbody>
      @foreach ($staff as $k)
      <tr><th scope="row">@if ($manage && $k->active)<button class="link" data-dialog="/isian/susun?id={{ $k->id }}&minggu={{ $days[0] }}">{{ $k->name }}</button>@else{{ $k->name }}@endif<small>{{ $k->active ? $k->detail : 'Tidak aktif lagi' }}</small></th>
        @foreach ($days as $d)
        @php
            $x = $grid[$k->id][$d] ?? null;
            [$main, $sub, $tone] = match (true) {
                ! $x => ['', '', 'none'],
                $x->status === 'hadir' => [$x->store->name, $manage && $x->late() ? 'Terlambat '.$x->late().' mnt' : ($manage && $d < $today && $x->unfinished() ? 'Jam pulang kosong' : 'Hadir'), $manage && ($x->late() || ($d < $today && $x->unfinished())) ? 'came warn' : 'came'],
                $x->status === 'jadwal' => [$x->store->name, $d < $today ? 'Belum diabsen' : '', $d < $today ? 'late' : 'plan'],
                $x->status === 'libur' => ['Libur', '', 'off'],
                default => [$manage ? Roster::STATUS[$x->status] : 'Tidak masuk', $x->store->name ?? '', 'away'],
            };
            $time = $x?->working() ? $x->hours($manage) : '';
            $say = "$k->name, ".Fmt::date($d, 'l j F').': '.($main ? implode(', ', array_filter([$main, $time, $sub])) : 'belum dijadwalkan');
        @endphp
        <td class="{{ $d === $today ? 'now' : '' }}"><{{ $tag = $manage && ($k->active || $d <= $today) ? 'button' : 'div' }} class="slot {{ $tone }}" @if ($tag === 'button') type="button" data-dialog="/isian/hari?id={{ $k->id }}&tanggal={{ $d }}" aria-label="{{ $say }}" @endif @if ($manage && $x?->note) data-tip="{{ $x->note }}" @endif><i>{{ Fmt::date($d, 'D j') }}</i><b>{{ $main ?: '–' }}</b>@if ($time)<small class="jam">{{ $time }}</small>@endif @if ($sub)<small class="st">{{ $sub }}</small>@endif</{{ $tag }}></td>
        @endforeach</tr>
      @endforeach
    </tbody></table>
    @endif
  </section>
  @if ($manage)<div class="bar"><p class="hint">Ketuk satu kotak untuk mengubah hari itu. Ketuk nama untuk menyusun jadwal mingguannya. Ketuk nama toko untuk mengubahnya.</p><button class="btn sm" data-dialog="/isian/toko"><x-ikon n="plus"/>Tambah toko</button></div>@endif
</div>
@endsection
