@extends('layouts.app')
@section('title', auth()->user()->name)
@section('hello', 'Selamat datang')
@section('content')
@php
    $i = $r['income']; $s = $r['sheet']; $est = $r['estimate']; $a = $s['acc'];
    $word = fn ($n) => $n < 0 ? 'rugi' : 'laba';
    [$big, $unit] = Fmt::short($s['assets']);
    $what = ['edu' => 'Mainan edukasi', 'nasi' => 'Makanan', 'booth' => 'Minuman', 'sewa' => "$tenants penyewa"];
@endphp
<div class="dash">
  <section class="hero">
    <span class="chip">Ringkasan Usaha</span>
    <h1><span class="ln"><span>{{ ucfirst($word($i['net'])) }} {{ Fmt::month($cols[3]['ym'], 'F') }}</span></span><span class="ln"><span>{{ Fmt::jt(abs($i['net'])) }}</span></span></h1>
    <p class="blurb">Omzet {{ Fmt::jt($i['revenue']) }} sampai {{ now()->translatedFormat('j F') }}, dikurangi HPP {{ Fmt::jt($i['hpp']) }} dan biaya {{ Fmt::jt($i['beban']) }}. {{ $unpaid ? "Gaji $unpaid karyawan belum dicatat." : '' }} Perkiraan sampai akhir bulan: {{ $word($est['net']) }} {{ Fmt::jt(abs($est['net'])) }}.</p>
  </section>
  <section class="rail">
    <a class="card big" href="/laporan/neraca" style="--i:0">
      <div class="place">Total Aset <x-ikon n="book"/></div>
      <div><div class="big-temp">{{ $big }}<i>{{ $unit }}</i></div><div style="margin-top:1rem"><x-tanda :ok="$s['diff'] === 0">{{ $s['diff'] === 0 ? 'Neraca seimbang' : 'Neraca selisih '.Fmt::rp($s['diff']) }}</x-tanda></div></div>
      <div class="metrics">@foreach (['Kas & bank' => ($a['1-1100'] ?? 0) + ($a['1-1200'] ?? 0), 'Piutang' => $a['1-1300'] ?? 0, 'Utang' => $s['liabilities']] as $l => $v)<div><small>{{ $l }}</small>{{ Fmt::brief($v) }}</div>@endforeach</div>
    </a>
    @foreach ($what as $b => $sub)
    <a class="card row" href="/laporan" style="--i:{{ $loop->iteration }}">
      <div><span class="sub">{{ $sub }}</span><strong>{{ config('ccm.units')[$b] }}</strong><span class="sub">Laba kotor {{ Fmt::brief($r['units'][$b]['gross'] ?? 0) }}</span></div>
      <div class="val">{{ Fmt::brief($r['units'][$b]['revenue'] ?? 0) }}<x-ikon :n="config('ccm.unit_icons')[$b]"/></div></a>
    @endforeach
  </section>
  <section class="forecast" aria-label="Laba bersih per bulan">
    <div class="cap"><span>Laba bersih per bulan, juta rupiah</span><span class="key">Tercatat</span><span class="key dash-key">Perkiraan</span></div>
    <div class="six">@foreach ($cols as $k => $c)
      @php
          $d = $k ? $c['net'] - $cols[$k - 1]['net'] : 0;
          $dir = ! $k || abs($d) < abs($cols[$k - 1]['net']) * .03 ? 'flat' : ($d > 0 ? 'up' : 'down');
          $tip = implode("\n", [Fmt::month($c['ym']).($c['i'] < 0 ? '' : ' (perkiraan)'), 'Pendapatan '.Fmt::rp($c['revenue']), 'HPP '.Fmt::rp($c['hpp']), 'Biaya '.Fmt::rp($c['beban']), 'Laba bersih '.Fmt::rp($c['net'])]);
      @endphp
      <div class="temp" style="--i:{{ $k }}" tabindex="0" data-tip="{{ $tip }}">{{ Fmt::neg($c['net']).Fmt::id($c['net'] / 1e6, 1) }}<x-ikon :n="$dir"/></div>@endforeach</div>
    <svg class="wave" viewBox="0 0 835 230" preserveAspectRatio="none" aria-hidden="true">
      <clipPath id="wclip"><rect class="wipe" width="835" height="260" y="-10"/></clipPath>
      <g clip-path="url(#wclip)"><path d="{{ $wave['area'] }}" fill="url(#wf)"/><path d="{{ $wave['plan'] }}" fill="none" stroke="#fff" stroke-width="3" stroke-dasharray="7 7" vector-effect="non-scaling-stroke"/></g>
      @foreach ([[6.2, .17], [4.6, .26], [3.4, 1]] as [$sw, $o])<path class="wline" pathLength="1" d="{{ $wave['actual'] }}" fill="none" stroke="url(#wg)" stroke-width="{{ $sw }}" stroke-opacity="{{ $o }}" stroke-linecap="round"/>@endforeach
    </svg>
    <div class="six days">@foreach ($cols as $k => $c)<span class="{{ $c['i'] ? '' : 'on' }}" style="--i:{{ $k }}">{{ Fmt::month($c['ym'], 'M') }}</span>@endforeach</div>
  </section>
</div>
@endsection
