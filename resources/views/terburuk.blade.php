@extends('layouts.app')
@section('title', 'Proyeksi Usaha')
@section('content')
@php
    $what = [
        'sepi' => 'Kurangi belanja stok minggu itu juga, bundel mainan dengan menu, dan tahan biaya promosi yang tidak menghasilkan.',
        'penyewa' => 'Minta pemberitahuan pindah minimal 2 bulan di kontrak dan simpan deposit utuh, jangan dipakai belanja.',
        'bahan' => 'Hitung ulang modal per porsi di Stok > Menu & resep, lalu sesuaikan harga atau porsi. Cari pemasok kedua.',
        'kurs' => 'Hitung harga jual dari harga beli berikutnya, bukan harga beli lama. Imbangi dengan stok dari Jakarta.',
        'impor' => 'Pakai asuransi kiriman, pecah pesanan besar, dan bayar sebagian setelah barang diterima.',
        'listrik' => 'Batasi stok bahan mudah basi untuk 3 sampai 4 hari dan jadwalkan servis kulkas.',
        'tutup' => 'Simpan dana darurat minimal 3 bulan biaya tetap dan siapkan penjualan online.',
        'gabungan' => 'Ini batas terberat. Kasnya harus tetap di atas nol; bila tidak, tambah dana darurat sebelum ekspansi.',
    ];
    $monthly = $base['fixed'] - $base['depreciation'];
@endphp
<div class="page">
  <div class="bar"><x-tab base="/proyeksi" :list="['' => 'Proyeksi', 'terburuk' => 'Uji terburuk']" now="terburuk"/><div><select data-query="bulan" aria-label="Jangka waktu">@foreach ([3, 6, 12] as $x)<option value="{{ $x }}" @selected($x === $n)>{{ $x }} bulan ke depan</option>@endforeach</select></div></div>
  <div class="stats"><x-stat label="Kas & bank sekarang">{{ Fmt::jt($base['cash']) }}</x-stat><x-stat label="Biaya tetap per bulan">{{ Fmt::jt($monthly) }}</x-stat>
    <x-stat label="Tahan tanpa pemasukan" :tone="$p['runway'] !== null && $p['runway'] < 3 ? 'down' : ''">{{ $p['runway'] === null ? '–' : Fmt::id($p['runway'], 1).' bulan' }}</x-stat><x-stat label="Laba normal {{ $n }} bulan">{{ Fmt::jt($p['chosen']['total']) }}</x-stat></div>
  <section class="card"><h2>Kalau keadaan memburuk, apakah usaha bertahan?</h2><x-tabel><x-slot:head><th>Kejadian</th><th class="n opt">Hasil {{ $n }} bulan</th><th class="n opt">Dampak</th><th class="n opt">Kas terendah</th><th>Kesimpulan</th></x-slot:head>
    @foreach ($p['stress'] as $s)<tr><td class="wrap"><b>{{ $s['label'] }}</b><small>{{ $s['what'] }}</small></td><x-angka :class="'opt '.($s['total'] < 0 ? 'down' : '')" :v="$s['total']"/><x-angka class="opt" :v="$s['impact']"/><x-angka :class="'opt '.($s['min_cash'] < 0 ? 'down' : '')" :v="$s['min_cash']"/><td><x-tanda :ok="$s['broke'] === null">{{ $s['broke'] === null ? 'Bertahan' : 'Kas habis '.Fmt::month($s['broke'], 'M Y') }}</x-tanda></td></tr>@endforeach
  </x-tabel></section>
  <section class="card"><h2>Yang perlu disiapkan</h2><div class="plans">@foreach ($p['stress'] as $s)<div><b>{{ $s['label'] }}</b><p>{{ $what[$s['key']] }}@if ($s['need'] > 0) Perlu tambahan dana {{ Fmt::jt($s['need']) }}.@endif</p></div>@endforeach</div></section>
  <section class="card"><details><summary>Cara menghitung</summary><ol>
    <li>Dimulai dari rata-rata penjualan dan biaya bulan-bulan terakhir, lalu tiap kejadian diterapkan mulai bulan depan.</li>
    <li>Biaya tetap dan gaji dianggap tetap dibayar penuh walau toko sepi atau tutup.</li>
    <li>Tahan tanpa pemasukan = kas dan bank dibagi biaya tetap per bulan (tanpa penyusutan).</li>
    <li>Besaran tiap kejadian adalah asumsi untuk menguji ketahanan, bukan ramalan.</li></ol></details></section>
</div>
@endsection
