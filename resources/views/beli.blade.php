@extends('layouts.app')
@section('title', 'Pembelian & Utang')
@section('content')
@php($who = fn ($o) => $people[$o['contact_id']]->name ?? 'Jurnal manual')
<div class="page">
  <div class="bar"><div><button class="btn" data-dialog="/isian/kontak?jenis=pemasok">Tambah pemasok</button></div><button class="btn main" data-dialog="/isian/beli"><x-ikon n="plus"/>Catat pembelian</button></div>
  <div class="stats"><x-stat label="Pembelian bulan ini">{{ Fmt::rp($month) }}</x-stat><x-stat label="Utang ke pemasok">{{ Fmt::rp(array_sum(array_column($debts, 'amount'))) }}</x-stat><x-stat label="Barang di perjalanan">{{ Fmt::rp(array_sum(array_column($transit, 'amount'))) }}</x-stat></div>
  @if ($transit)
  <section class="card"><h2>Kiriman belum datang</h2><x-tabel><x-slot:head><th>Pembelian</th><th class="opt">Dibeli</th><th class="n">Nilai</th><th></th></x-slot:head>
    @foreach ($transit as $o)
    @php($e = $origins[$o['entry_id']])
    <tr><td><x-transaksi :e="$e"/><small>{{ $who($o) }}</small></td><td class="opt">{{ Fmt::date($e->date) }}</td><td class="n">{{ Fmt::rp($o['amount']) }}</td><td class="n"><button class="btn sm" data-dialog="/isian/terima?id={{ $e->id }}">Terima</button></td></tr>@endforeach
  </x-tabel></section>
  @endif
  <section class="card"><h2>Utang belum lunas</h2><x-tabel :ada="(bool) $debts" kosong="Tidak ada utang."><x-slot:head><th>Pemasok</th><th class="opt">Sejak</th><th class="n">Sisa utang</th><th></th></x-slot:head>
    @foreach ($debts as $o)<tr><td>{{ $who($o) }}<small>{{ $origins[$o['entry_id']]->memo ?? '' }}</small></td><td class="opt">{{ isset($origins[$o['entry_id']]) ? Fmt::date($origins[$o['entry_id']]->date) : '' }}</td><td class="n">{{ Fmt::rp($o['amount']) }}</td><td class="n">@if ($o['amount'] > 0)<button class="btn sm" data-dialog="/isian/bayar?ref={{ urlencode($o['ref']) }}">Bayar</button>@endif</td></tr>@endforeach
  </x-tabel></section>
  <section class="card"><h2>Riwayat pembelian</h2><x-tabel :ada="$list->isNotEmpty()"><x-slot:head><th>Pembelian</th><th class="opt">Tanggal</th><th class="opt">Asal</th><th class="n">Nilai</th><th class="opt">Pembayaran</th></x-slot:head>
    @foreach ($list as $e)<tr class="{{ $e->reversal ? 'void' : '' }}"><td><x-transaksi :e="$e"/><small>{{ $e->contact?->name }}{{ $e->reversal ? ' · dibatalkan' : '' }}</small></td><td class="opt">{{ Fmt::date($e->date) }}</td><td class="opt">{{ $e->contact?->detail }}</td><td class="n">{{ Fmt::rp($e->lines->sum('c')) }}</td><td class="opt">{{ app(App\Services\Engine::class)->account($e->lines->firstWhere('c', '>', 0)->acc) }}</td></tr>@endforeach
  </x-tabel>{{ $list->links('partials.halaman') }}</section>
</div>
@endsection
