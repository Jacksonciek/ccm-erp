@php($safe = $p['first_loss'] === null)
<div class="stats"><x-stat :label="'Total '.($p['total'] < 0 ? 'rugi' : 'laba').' '.$n.' bulan'" :tone="$p['total'] < 0 ? 'down' : 'up'">{{ Fmt::jt(abs($p['total'])) }}</x-stat><x-stat label="Mulai rugi" :tone="$safe ? '' : 'down'">{{ $safe ? 'Tidak ada' : Fmt::month($p['first_loss'], 'M Y') }}</x-stat>
  <x-stat label="Titik impas penjualan">{{ $p['bep'] === null ? 'Tidak tercapai' : Fmt::jt($p['bep']).'/bln' }}</x-stat><x-stat :label="($p['safety'] ?? 0) < 0 ? 'Penjualan harus naik' : 'Batas aman turun'" :tone="($p['safety'] ?? 0) < 0 ? 'down' : ''">{{ $p['safety'] === null ? '–' : Fmt::pct(abs($p['safety'])) }}</x-stat></div>
<section class="card"><h2>Laba bersih per bulan</h2><div id="chart"></div></section>
<section class="card"><h2>Rincian per bulan</h2><x-tabel><x-slot:head><th>Bulan</th><th class="n">Pendapatan</th><th class="n opt">HPP</th><th class="n opt">Biaya tetap</th><th class="n">Laba bersih</th><th class="n">Perkiraan kas</th></x-slot:head>
  @foreach ($p['rows'] as $x)<tr><td>{{ Fmt::month($x['ym'], 'M Y') }}</td><x-angka :v="$x['revenue']"/><x-angka class="opt" :v="$x['hpp']"/><x-angka class="opt" :v="$x['fixed']"/><x-angka :class="$x['net'] < 0 ? 'down' : ''" :v="$x['net']"/><x-angka :class="$x['cash'] < 0 ? 'down' : ''" :v="$x['cash']"/></tr>@endforeach
</x-tabel></section>
<section class="card"><details><summary>Cara menghitung</summary><ol>
  <li>Dasar angka: {{ $base['months'] ? 'rata-rata '.implode(', ', array_map(fn ($m) => Fmt::month($m, 'F'), $base['months'])) : 'laju penjualan bulan berjalan' }}. Penjualan {{ Fmt::rp(array_sum(array_column($base['units'], 'revenue'))) }} dan biaya tetap {{ Fmt::rp($base['fixed']) }} per bulan.</li>
  <li>Laba = penjualan + sewa masuk ({{ Fmt::rp($base['rent']) }}) − HPP − biaya tetap. HPP naik turun mengikuti penjualan; sewa dan gaji tidak.</li>
  <li>Titik impas = (biaya tetap − sewa masuk) ÷ margin kotor ({{ Fmt::pct($p['margin']) }}). Di bawah angka ini usaha rugi.</li>
  <li>Batas aman = seberapa jauh penjualan boleh turun sebelum mulai rugi.</li>
  <li>Perkiraan kas dimulai dari saldo kas dan bank hari ini. Belum termasuk belanja stok tambahan, pelunasan utang, dan prive.</li></ol></details></section>
