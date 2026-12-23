@extends('layouts.app')
@section('title', 'Sewa, Gaji & Biaya')
@section('content')
@php($engine = app(App\Services\Engine::class)) @php($name = fn ($e, $side) => $engine->account($e->lines->firstWhere($side, '>', 0)->acc ?? ''))
<div class="page">
  @component('partials.operasional', compact('tab', 'm', 'months'))@slot('action')<button class="btn main" data-dialog="/isian/kas"><x-ikon n="plus"/>Catat kas & biaya</button>@endslot @endcomponent
  <div class="stats"><x-stat label="Kas di tangan">{{ Fmt::rp($acc['1-1100'] ?? 0) }}</x-stat><x-stat label="Bank & QRIS">{{ Fmt::rp($acc['1-1200'] ?? 0) }}</x-stat></div>
  <section class="card"><x-tabel :ada="$list->isNotEmpty()" :kosong="'Belum ada transaksi di '.Fmt::month($m).'.'"><x-slot:head><th>Transaksi</th><th class="opt">Tanggal</th><th class="opt">Akun</th><th class="n">Jumlah</th></x-slot:head>
    @foreach ($list as $e)<tr class="{{ $e->reversal || $e->reversal_of ? 'void' : '' }}"><td><x-transaksi :e="$e"/><small>{{ $e->number() }}</small></td><td class="opt">{{ Fmt::date($e->date) }}</td><td class="opt">{{ $name($e, 'd') }} ← {{ $name($e, 'c') }}</td><td class="n">{{ Fmt::rp($e->lines->sum('d')) }}</td></tr>@endforeach
  </x-tabel>{{ $list->links('partials.halaman') }}</section>
</div>
@endsection
