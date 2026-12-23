@extends('layouts.app')
@section('title', 'Proyeksi Usaha')
@section('content')
<div class="page">
  <div class="bar"><x-tab base="/proyeksi" :list="['' => 'Proyeksi', 'terburuk' => 'Uji terburuk']"/><div>
    <div class="tabs" role="group" aria-label="Skenario">@foreach ($scenarios as $k => $l)<button data-act="scenario" data-arg="{{ $k }}" aria-pressed="{{ $k === 'dasar' ? 'true' : 'false' }}">{{ $l }}</button>@endforeach<button data-act="scenario" data-arg="sendiri" aria-pressed="false">Atur sendiri</button></div>
    <select id="horizon" aria-label="Jangka waktu">@foreach ([3, 6, 12] as $n)<option value="{{ $n }}" @selected($n === 6)>{{ $n }} bulan ke depan</option>@endforeach</select></div></div>
  <div class="proj"><section class="card"><h2>Asumsi</h2><div class="sliders">@foreach ([['volume', 'Penjualan dibanding rata-rata', -80, 50], ['growth', 'Pertumbuhan per bulan', -10, 10], ['cost', 'Kenaikan harga bahan & barang', -20, 50], ['fixed', 'Kenaikan biaya tetap & gaji', -20, 50]] as [$k, $l, $a, $b])<label class="f"><span>{{ $l }}<output id="o-{{ $k }}">0%</output></span><input type="range" min="{{ $a }}" max="{{ $b }}" value="0" data-slider="{{ $k }}"></label>@endforeach</div></section>
    <div class="right" id="proj-out" aria-live="polite"><section class="card"><p class="empty">Menghitung…</p></section></div></div>
</div>
@endsection
@push('scripts')<script src="{{ Aset::url('js/proyeksi.js') }}" defer></script>@endpush
