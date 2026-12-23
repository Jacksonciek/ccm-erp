@extends('layouts.app')
@section('title', 'Laporan Akuntansi')
@section('content')
@php($tabs = App\Http\Controllers\ReportController::TABS)
<div class="page">
  <div class="bar"><x-tab base="/laporan" :list="$tabs" :now="$tab" :query="'periode='.$p"/><div>
    <select data-query="periode" aria-label="Periode">@foreach ($months as $x)<option value="{{ $x }}" @selected($x === $p)>{{ Fmt::month($x) }}</option>@endforeach @foreach ($months->map(fn ($x) => substr($x, 0, 4))->unique() as $y)<option value="{{ $y }}" @selected($y === $p)>Tahun {{ $y }}</option>@endforeach<option value="semua" @selected($p === 'semua')>Semua</option></select>
    @if ($tab === 'jurnal')<button class="btn" data-dialog="/isian/jurnal"><x-ikon n="plus"/>Jurnal manual</button>@endif
    <button class="btn" data-act="csv" data-arg="{{ 'ccm-erp-'.($tab ?: 'laba-rugi')."-$p" }}">Unduh CSV</button><button class="btn opt" data-act="print">Cetak</button></div></div>
  <div class="printhead"><h2>{{ config('app.name') }}: {{ $tabs[$tab] }}</h2><p>{{ $label }}</p></div>
  @include('laporan.'.($tab ?: 'laba-rugi'))
</div>
@endsection
