@extends('layouts.dasar')
@php
    $user = auth()->user();
    $manage = $user->manages();
    $menu = $manage
        ? ['/' => ['Beranda', 'grid'], '/kasir' => ['Kasir', 'cart'], '/stok' => ['Stok', 'box'], '/beli' => ['Beli', 'truck'], '/operasional' => ['Operasi', 'wallet'], '/jadwal' => ['Jadwal', 'cal'], '/laporan' => ['Laporan', 'book'], '/proyeksi' => ['Proyeksi', 'trend']]
        : ['/kasir' => ['Kasir', 'cart'], '/stok' => ['Stok', 'box'], '/jadwal' => ['Jadwal', 'cal']];
    $here = '/'.request()->segment(1);
@endphp
@section('body')
<div class="stage" id="stage">
  <div class="bg"></div>
  <aside class="sidebar" id="sidebar">
    <a class="logo" href="{{ $manage ? '/' : '/kasir' }}" aria-label="{{ config('app.name') }}"><svg aria-hidden="true"><use href="#i-logo"/></svg></a>
    <nav class="nav" aria-label="Menu utama">@foreach ($menu as $url => [$label, $icon])<a href="{{ $url }}" aria-label="{{ $label }}" @if ($url === $here) aria-current="page" @endif><x-ikon :n="$icon"/><span>{{ $label }}</span></a>@endforeach</nav>
    @if ($manage)<div class="side-foot"><a href="/pengaturan" aria-label="Pengaturan" @if ($here === '/pengaturan') aria-current="page" @endif><x-ikon n="gear"/><span>Pengaturan</span></a></div>@endif
  </aside>
  <header class="header" id="header">
    <div><div class="hello">@yield('hello', config('app.name'))</div><div class="who">@yield('title')</div></div>
    <div class="tools">
      @if ($manage)
      <button class="tool" style="--i:0" data-template="t-catat" aria-label="Catat transaksi"><x-ikon n="plus"/></button>
      <button class="tool" style="--i:1" data-dialog="/cari" aria-label="Cari"><x-ikon n="search"/></button>
      @endif
      <button class="tool" style="--i:2" data-dialog="/pemberitahuan" aria-label="Pemberitahuan: {{ $alertCount }}"><x-ikon n="bell"/>@if ($alertCount)<b>{{ $alertCount }}</b>@endif</button>
      <button class="tool avatar" style="--i:3" data-template="t-akun" aria-label="Akun {{ $user->name }}"><svg aria-hidden="true"><use href="#i-avatar"/></svg></button>
    </div>
  </header>
  <main class="view enter" id="view" tabindex="-1">@yield('content')</main>
</div>
<template id="t-akun"><x-dialog :judul="$user->name">
  <p class="muted">{{ config('ccm.roles')[$user->role] }} · {{ $user->email }}</p>
  @if (config('ccm.demo'))<p>Ini data contoh. Semua nama, harga, dan transaksi di sini karangan.</p>@endif
  <p class="err" role="alert"></p>
  <form method="post" action="/keluar" id="keluar" class="act">@csrf @if ($manage)<a class="btn" href="/pengaturan">Pengaturan</a>@endif<button class="btn main">Keluar</button></form>
</x-dialog></template>
@if ($manage)
<template id="t-catat"><x-dialog judul="Catat transaksi"><div class="menu">
  <a class="btn" href="/kasir"><x-ikon n="cart"/>Penjualan</a>
  <button class="btn" data-dialog="/isian/beli"><x-ikon n="truck"/>Pembelian barang & bahan</button>
  <a class="btn" href="/operasional"><x-ikon n="door"/>Sewa tempat</a>
  <a class="btn" href="/operasional/gaji"><x-ikon n="wallet"/>Gaji karyawan</a>
  <button class="btn" data-dialog="/isian/kas"><x-ikon n="wallet"/>Biaya, modal & kas</button>
  <button class="btn" data-dialog="/isian/rusak"><x-ikon n="warn"/>Barang rusak atau basi</button>
  <button class="btn" data-dialog="/isian/opname"><x-ikon n="box"/>Stok opname</button>
  <button class="btn" data-dialog="/isian/jurnal"><x-ikon n="book"/>Jurnal manual</button>
</div></x-dialog></template>
@endif
@endsection
