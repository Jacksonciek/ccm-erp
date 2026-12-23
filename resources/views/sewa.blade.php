@extends('layouts.app')
@section('title', 'Sewa, Gaji & Biaya')
@section('content')
@php
    $who = fn ($o) => $people[$o['contact_id']]->name ?? 'Jurnal manual';
    $byEntry = array_column($due, null, 'entry_id'); $owner = auth()->user()->isOwner();
@endphp
<div class="page">
  @component('partials.operasional', compact('tab', 'm', 'months'))@slot('action')<button class="btn main" data-dialog="/isian/kontak?jenis=penyewa"><x-ikon n="plus"/>Tambah penyewa</button>@endslot @endcomponent
  <div class="stats"><x-stat label="Pendapatan sewa per bulan">{{ Fmt::rp($tenants->sum('amount')) }}</x-stat><x-stat label="Belum dibayar penyewa" :tone="$due ? 'down' : ''">{{ Fmt::rp(array_sum(array_column($due, 'amount'))) }}</x-stat><x-stat label="Deposit dititipkan">{{ Fmt::rp(array_sum(array_column($deposits, 'amount'))) }}</x-stat></div>
  <section class="card"><h2>Penyewa tempat</h2><x-tabel :ada="$tenants->isNotEmpty()" kosong="Belum ada penyewa."><x-slot:head><th>Penyewa</th><th class="n opt">Sewa per bulan</th><th class="n opt">Deposit</th><th class="n">{{ Fmt::month($m, 'F') }}</th></x-slot:head>
    @foreach ($tenants as $t)
    @php($bill = $bills[$t->id] ?? null) @php($o = $bill ? ($byEntry[$bill->id] ?? null) : null) @php($held = collect($deposits)->where('contact_id', $t->id)->sum('amount'))
    <tr><td><button class="link" data-dialog="/isian/kontak?id={{ $t->id }}">{{ $t->name }}</button><small>{{ $t->detail }}</small></td><td class="n opt">{{ Fmt::rp($t->amount) }}</td>
      <td class="n opt">@if ($held){{ Fmt::rp($held) }}@else<button class="btn sm" data-dialog="/isian/deposit?id={{ $t->id }}">Terima deposit</button>@endif</td>
      <td class="n">@if (! $bill)<button class="btn sm" data-dialog="/isian/tagih?id={{ $t->id }}&bulan={{ $m }}">Buat tagihan</button>@elseif ($o)<button class="btn sm" data-dialog="/isian/bayar?ref={{ urlencode($o['ref']) }}">Terima bayar</button>@else<x-tanda :ok="true">Lunas</x-tanda>@endif</td></tr>
    @endforeach
  </x-tabel></section>
  <section class="card"><h2>Tagihan belum lunas</h2><x-tabel :ada="(bool) $due" kosong="Semua sewa sudah lunas."><x-slot:head><th>Penyewa</th><th class="n">Sisa</th><th class="n opt">Umur</th><th></th></x-slot:head>
    @foreach ($due as $o)
    @php($e = $origins[$o['entry_id']])
    <tr><td>{{ $who($o) }}<small>{{ $e->period ? Fmt::month($e->period) : Fmt::date($e->date) }}</small></td><td class="n">{{ Fmt::rp($o['amount']) }}</td><td class="n opt">{{ (int) today()->parse($e->date)->diffInDays(today()) }} hari</td><td class="n">@if ($o['amount'] > 0)<button class="btn sm" data-dialog="/isian/bayar?ref={{ urlencode($o['ref']) }}">Terima bayar</button>@if ($owner) <button class="btn sm opt" data-dialog="/isian/hapus?ref={{ urlencode($o['ref']) }}">Tidak tertagih</button>@endif @endif</td></tr>@endforeach
  </x-tabel></section>
  @if ($deposits)
  <section class="card"><h2>Deposit penyewa</h2><x-tabel><x-slot:head><th>Penyewa</th><th class="n">Sisa deposit</th><th></th></x-slot:head>
    @foreach ($deposits as $o)<tr><td>{{ $who($o) }}</td><td class="n">{{ Fmt::rp($o['amount']) }}</td><td class="n"><button class="btn sm" data-dialog="/isian/pakaideposit?ref={{ urlencode($o['ref']) }}">Pakai / kembalikan</button></td></tr>@endforeach
  </x-tabel></section>
  @endif
</div>
@endsection
