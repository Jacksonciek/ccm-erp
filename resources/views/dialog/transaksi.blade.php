@php($open = ! $e->reversal && ! $e->reversal_of && $left > 0) @php($transit = json_decode($e->meta, true)['transit'] ?? false)
<x-dialog :judul="$e->memo">
<p class="muted">{{ Fmt::date($e->date) }} · {{ $e->number() }} · {{ $e->kindName() }}{{ $e->user ? ' · oleh '.$e->user->name : '' }}{{ $e->reversal ? ' · dibatalkan' : '' }}</p>
<x-tabel><x-slot:head><th>Akun</th><th class="n">Debit</th><th class="n">Kredit</th></x-slot:head>
  @foreach ($e->lines as $l)<tr class="{{ $l->c ? 'credit' : '' }}"><td class="acc">{{ $engine->account($l->acc) }}<small>{{ $l->acc }} · {{ config('ccm.units')[$l->biz] }}</small></td><x-angka :v="$l->d"/><x-angka :v="$l->c"/></tr>@endforeach
  <tr class="grand"><td>Total</td><x-angka :v="$e->lines->sum('d')"/><x-angka :v="$e->lines->sum('c')"/></tr></x-tabel>
@if ($e->moves->isNotEmpty())<div><h2>Mutasi stok</h2><x-tabel><x-slot:head><th>Barang</th><th class="n">Jumlah</th><th class="n">Nilai</th></x-slot:head>
  @foreach ($e->moves as $m)<tr><td>{{ $m->item->name }}</td><td class="n">{{ $m->qty > 0 ? '+' : '' }}{{ Fmt::qty($m->qty) }} {{ $m->item->uom }}</td><x-angka :v="$m->value"/></tr>@endforeach</x-tabel></div>@endif
@if ($children->isNotEmpty())<div class="list">@foreach ($children as $c)<button class="btn" data-dialog="/transaksi/{{ $c->id }}"><x-ikon n="book"/>{{ $c->number() }} {{ $c->memo }}</button>@endforeach</div>@endif
<div class="act">
  @if (! $e->reversal && ! $e->reversal_of && auth()->user()->isOwner())<button class="btn" data-dialog="/isian/batal?id={{ $e->id }}">Batalkan</button>@endif
  @if ($e->kind === 'jual' && ! $e->reversal_of)@if ($open)<button class="btn" data-dialog="/isian/retur?id={{ $e->id }}">Retur</button>@endif<a class="btn" href="/struk/{{ $e->id }}" target="_blank">Struk</a>@endif
  @if ($e->kind === 'beli' && $open)@if ($transit)<button class="btn" data-dialog="/isian/terima?id={{ $e->id }}">Terima kiriman</button>@else<button class="btn" data-dialog="/isian/kembalikan?id={{ $e->id }}">Retur ke pemasok</button>@endif @endif
  <button class="btn main" data-act="close">Tutup</button></div>
</x-dialog>
