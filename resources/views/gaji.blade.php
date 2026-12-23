@extends('layouts.app')
@section('title', 'Sewa, Gaji & Biaya')
@section('content')
<div class="page">
  @component('partials.operasional', compact('tab', 'm', 'months'))@slot('action')<button class="btn main" data-dialog="/isian/kontak?jenis=karyawan"><x-ikon n="plus"/>Tambah karyawan</button>@endslot @endcomponent
  <div class="stats"><x-stat label="Gaji pokok per bulan">{{ Fmt::rp($staff->sum('amount')) }}</x-stat><x-stat :label="'Sudah dibayar, '.Fmt::month($m)">{{ Fmt::rp($paid->sum(fn ($e) => $e->lines->sum('d'))) }}</x-stat></div>
  <section class="card"><x-tabel :ada="$staff->isNotEmpty()" kosong="Belum ada karyawan."><x-slot:head><th>Karyawan</th><th class="opt">Usaha</th><th class="n">Gaji pokok</th><th class="n">{{ Fmt::month($m, 'F') }}</th></x-slot:head>
    @foreach ($staff as $k)<tr><td><button class="link" data-dialog="/isian/kontak?id={{ $k->id }}">{{ $k->name }}</button><small>{{ $k->detail }}</small></td><td class="opt">{{ config('ccm.units')[$k->biz] }}</td><td class="n">{{ Fmt::rp($k->amount) }}</td><td class="n">@if ($e = $paid[$k->id] ?? null)<button class="tag up" data-dialog="/transaksi/{{ $e->id }}"><x-ikon n="check"/>Dibayar</button>@else<button class="btn sm" data-dialog="/isian/gaji?id={{ $k->id }}&bulan={{ $m }}">Bayar gaji</button>@endif</td></tr>@endforeach
  </x-tabel></section>
</div>
@endsection
