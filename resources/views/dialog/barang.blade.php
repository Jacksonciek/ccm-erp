<x-dialog :judul="$i->name" :lebar="true">
@if ($i->kind === 'menu')
<div><x-tabel><x-slot:head><th>Bahan</th><th class="n">Per porsi</th><th class="n">Modal</th></x-slot:head>
  @foreach ($i->recipe as $r)<tr><td>{{ $r->item->name }}</td><td class="n">{{ Fmt::qty($r->qty) }} {{ $r->item->uom }}</td><td class="n">{{ Fmt::rp($r->qty / 1000 * $r->item->cost()) }}</td></tr>@endforeach</x-tabel></div>
<p>Modal {{ Fmt::rp($i->cost()) }} · Jual {{ Fmt::rp($i->price) }}</p>
@else
<p>Stok <b>{{ Fmt::qty($i->qty) }} {{ $i->uom }}</b> · Harga modal {{ Fmt::rp($i->cost()) }} · Nilai {{ Fmt::rp($i->value) }}</p>
<div><h2>Kartu stok</h2><x-tabel :ada="$moves->isNotEmpty()" kosong="Belum ada mutasi."><x-slot:head><th>Transaksi</th><th class="n">Masuk / keluar</th><th class="n">Sisa</th></x-slot:head>
  @foreach ($moves as $m)<tr><td>{{ $m->entry->memo }}<small>{{ Fmt::date($m->entry->date) }}</small></td><td class="n">{{ $m->qty > 0 ? '+' : '' }}{{ Fmt::qty($m->qty) }}</td><td class="n">{{ Fmt::qty($m->left) }}</td></tr>@endforeach</x-tabel></div>
@if ($count > 40)<p class="hint">Menampilkan 40 mutasi terakhir dari {{ $count }}.</p>@endif
@endif
<div class="act"><button class="btn" data-dialog="/isian/sembunyikan?id={{ $i->id }}">Berhenti dijual</button>@if ($i->qty > 0)<button class="btn" data-dialog="/isian/rusak?id={{ $i->id }}">Catat rusak</button><button class="btn" data-dialog="/isian/opname?id={{ $i->id }}">Stok opname</button>@endif<button class="btn main" data-dialog="/isian/barang?id={{ $i->id }}">Ubah</button></div>
</x-dialog>
