@extends('layouts.app')
@section('title', 'Stok Barang')
@section('content')
@php($manage = auth()->user()->manages())
<div class="page">
  <div class="bar"><x-tab base="/stok" :list="['' => 'Mainan', 'bahan' => 'Bahan baku', 'menu' => 'Menu & resep']" :now="$kind === 'mainan' ? '' : $kind"/>
    @if ($manage)<div>@if ($kind !== 'menu')<button class="btn" data-dialog="/isian/rusak">Catat rusak</button><button class="btn" data-dialog="/isian/opname">Stok opname</button>@endif<button class="btn main" data-dialog="/isian/barang?jenis={{ $kind }}"><x-ikon n="plus"/>Tambah {{ $kind }}</button></div>@endif</div>
  <div class="stats">@if ($manage)<x-stat label="Nilai stok mainan">{{ Fmt::rp($toys) }}</x-stat><x-stat label="Nilai stok bahan">{{ Fmt::rp($food) }}</x-stat>@endif<x-stat label="Perlu diisi ulang" :tone="$low ? 'down' : ''">{{ $low }} barang</x-stat></div>
  <section class="card"><x-tabel :ada="$items->isNotEmpty()">
    <x-slot:head><th>{{ $kind === 'menu' ? 'Menu' : 'Barang' }}</th>
      @if ($kind !== 'menu')<th class="n">Stok</th><th class="n opt">Minimum</th>@endif
      @if ($manage)<th class="n">{{ $kind === 'menu' ? 'Modal per porsi' : 'Harga modal' }}</th>@endif
      @if ($kind !== 'bahan')<th class="n">Harga jual</th>@if ($manage)<th class="n opt">Margin</th>@endif @endif
      @if ($kind === 'menu')<th class="n opt">Bisa dibuat</th>@else @if ($manage)<th class="n opt">Nilai stok</th>@endif<th class="opt">Status</th>@endif</x-slot:head>
    @foreach ($items as $i)
    @php($cost = $i->cost())
    <tr><td>@if ($manage)<button class="link" data-dialog="/barang/{{ $i->id }}">{{ $i->name }}</button>@else<b>{{ $i->name }}</b>@endif<small>{{ $i->sku }}{{ $kind === 'mainan' ? '' : ' · '.config('ccm.units')[$i->biz] }}</small></td>
      @if ($kind !== 'menu')<td class="n {{ $i->isLow() ? 'down' : '' }}">{{ Fmt::qty($i->qty) }} {{ $i->uom }}</td><td class="n opt">{{ Fmt::qty($i->min) }}</td>@endif
      @if ($manage)<td class="n">{{ Fmt::rp($cost) }}</td>@endif
      @if ($kind !== 'bahan')<td class="n">{{ Fmt::rp($i->price) }}</td>@if ($manage)<td class="n opt {{ $i->price > $cost ? '' : 'down' }}">{{ $cost && $i->price ? Fmt::pct(($i->price - $cost) / $i->price) : '–' }}</td>@endif @endif
      @if ($kind === 'menu')<td class="n opt">{{ $i->available() }} {{ $i->uom }}</td>@else @if ($manage)<td class="n opt">{{ Fmt::rp($i->value) }}</td>@endif<td class="opt"><x-tanda :ok="$i->qty > 0 && ! $i->isLow()">{{ $i->qty <= 0 ? 'Habis' : ($i->isLow() ? 'Menipis' : 'Aman') }}</x-tanda></td>@endif</tr>
    @endforeach
  </x-tabel></section>
</div>
@endsection
