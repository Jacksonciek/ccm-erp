@extends('layouts.app')
@section('title', 'Kasir & Rekap')
@section('content')
@php
    $user = auth()->user(); $units = config('ccm.units');
    $data = ['user' => $user->id, 'manage' => $user->manages(), 'open' => $user->manages() || $shift, 'today' => today()->toDateString(), 'discount' => config('ccm.max_discount')[$user->role],
        'items' => $items->mapWithKeys(fn ($i) => [$i->id => ['name' => $i->name, 'price' => $i->price, 'uom' => $i->uom, 'stock' => $i->available()]])];
@endphp
<div class="page">
  <div class="bar"><div class="tabs" role="group" aria-label="Usaha"><button data-act="posBiz" data-arg="" aria-pressed="true">Semua</button>@foreach (['edu', 'nasi', 'booth'] as $b)<button data-act="posBiz" data-arg="{{ $b }}" aria-pressed="false">{{ $units[$b] }}</button>@endforeach</div>
    <input class="search" type="search" id="pos-q" placeholder="Cari barang atau menu" aria-label="Cari barang atau menu">
    <div>@if ($shift)<span class="muted">Shift sejak {{ $shift->opened_at->translatedFormat('j M, H.i') }}</span><button class="btn" data-dialog="/isian/tutupshift">Tutup shift</button>@else<button class="btn {{ $user->manages() ? '' : 'main' }}" data-dialog="/isian/bukashift">Buka shift</button>@endif</div></div>
  @if (! $shift && ! $user->manages())<section class="card balance"><x-ikon n="warn"/><span>Buka shift dulu untuk mulai berjualan.</span></section>@endif
  <section class="card" id="queue" hidden></section>
  <div class="pos"><div class="goods" style="margin-top:0">@foreach ($items as $i)
    <button class="card good" data-act="cartAdd" data-arg="{{ $i->id }}" data-biz="{{ $i->biz }}" data-name="{{ mb_strtolower("$i->name $i->sku") }}"><x-ikon :n="config('ccm.unit_icons')[$i->biz]"/><strong>{{ $i->name }}</strong><span><b>{{ Fmt::rp($i->price) }}</b><span data-stock="{{ $i->id }}"></span></span></button>@endforeach
  </div><section class="card cart" id="cart" aria-label="Keranjang"></section></div>
  <div id="paybar"></div>
</div>
<script type="application/json" id="pos-data">@json($data)</script>
@endsection
@push('scripts')<script src="{{ Aset::url('js/kasir.js') }}" defer></script>@endpush
