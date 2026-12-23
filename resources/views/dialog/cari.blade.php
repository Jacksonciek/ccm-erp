@if (! $partial)<x-dialog judul="Cari"><input type="search" id="q" placeholder="Barang, penyewa, karyawan, atau transaksi" aria-label="Kata kunci" autofocus><div class="list" id="found"></div></x-dialog>
@elseif ($found)@foreach ($found as [$url, $icon, $text])<button class="btn" data-dialog="{{ $url }}"><x-ikon :n="$icon"/>{{ $text }}</button>@endforeach
@elseif (mb_strlen($q) >= 2)<p class="empty">Tidak ditemukan.</p>@endif
