@extends('layouts.app')
@section('title', 'Pengaturan')
@section('content')
@php($owner = auth()->user()->isOwner())
<div class="page">
  <section class="card"><div class="bar"><h2>Pemeriksaan pembukuan</h2><div>@if ($check)<x-tanda :ok="$check['ok']">{{ $check['ok'] ? 'Semua cocok' : 'Ada yang tidak cocok' }}</x-tanda>@endif @if ($owner)<form method="post" action="/pengaturan/periksa">@csrf<button class="btn">Periksa sekarang</button></form>@endif</div></div>
    <x-tabel :ada="(bool) $check" kosong="Belum pernah diperiksa."><x-slot:head><th>Pemeriksaan</th><th class="n opt">Keterangan</th><th class="n">Hasil</th></x-slot:head>
      @foreach ($check['checks'] ?? [] as $c)<tr><td>{{ $c['label'] }}</td><td class="n opt">{{ $c['detail'] }}</td><td class="n"><x-tanda :ok="$c['ok']">{{ $c['ok'] ? 'Cocok' : 'Tidak cocok' }}</x-tanda></td></tr>@endforeach</x-tabel>
    @if ($check)<p class="hint" style="margin-top:1.4rem">Terakhir diperiksa {{ Fmt::date($check['at'], 'j M Y, H.i') }}. Seluruh buku dihitung ulang dari transaksi pertama.</p>@endif</section>
  <div class="two">
    <section class="card"><div class="bar"><h2>Tutup buku</h2>@if ($owner)<button class="btn sm" data-dialog="/isian/tutupbuku">Atur</button>@endif</div><p>{{ $lock ? 'Transaksi sampai '.Fmt::date($lock).' sudah dikunci.' : 'Belum ada bulan yang dikunci.' }}</p></section>
    <section class="card"><div class="bar"><h2>Cadangan data</h2>@if ($owner)<form method="post" action="/pengaturan/cadangkan">@csrf<button class="btn sm">Cadangkan sekarang</button></form>@endif</div>
      @forelse ($backups as $b)<p>@if ($owner)<a class="link" href="/pengaturan/cadangan/{{ $b['name'] }}" download>{{ now()->setTimestamp($b['at'])->translatedFormat('j M Y, H.i') }}</a>@else{{ now()->setTimestamp($b['at'])->translatedFormat('j M Y, H.i') }}@endif <span class="muted">{{ Fmt::id($b['size'] / 1024) }} KB</span></p>@empty<p class="muted">Belum ada cadangan.</p>@endforelse
      @unless (config('ccm.backup_copy'))<p class="hint" style="margin-top:1rem">Cadangan masih di komputer yang sama. Isi CCM_BACKUP_COPY di .env supaya salinannya aman bila komputer rusak.</p>@endunless</section>
  </div>
  <section class="card"><div class="bar"><h2>Pengguna</h2>@if ($owner)<button class="btn sm" data-dialog="/isian/pengguna"><x-ikon n="plus"/>Tambah pengguna</button>@endif</div>
    <x-tabel><x-slot:head><th>Nama</th><th>Peran</th><th class="n">Status</th></x-slot:head>
      @foreach ($users as $u)<tr class="{{ $u->active ? '' : 'void' }}"><td>@if ($owner)<button class="link" data-dialog="/isian/pengguna?id={{ $u->id }}">{{ $u->name }}</button>@else<b>{{ $u->name }}</b>@endif<small>{{ $u->email }}</small></td><td>{{ config('ccm.roles')[$u->role] }}</td><td class="n">{{ $u->active ? 'Aktif' : 'Nonaktif' }}</td></tr>@endforeach</x-tabel></section>
  <section class="card"><h2>Shift kasir terakhir</h2><x-tabel :ada="$shifts->isNotEmpty()" kosong="Belum ada shift."><x-slot:head><th>Kasir</th><th class="n opt">Menurut catatan</th><th class="n opt">Dihitung</th><th class="n">Selisih</th></x-slot:head>
    @foreach ($shifts as $s)<tr><td>{{ $s->user->name }}<small>{{ $s->opened_at->translatedFormat('j M, H.i') }} sampai {{ $s->closed_at?->translatedFormat('j M, H.i') ?? 'sekarang' }}{{ $s->note ? " · $s->note" : '' }}</small></td>@if ($s->closed_at)<td class="n opt">{{ Fmt::rp($s->expected) }}</td><td class="n opt">{{ Fmt::rp($s->counted) }}</td><td class="n {{ $s->counted < $s->expected ? 'down' : '' }}">{{ $s->counted === $s->expected ? 'Pas' : Fmt::rp($s->counted - $s->expected) }}</td>@else<td class="n opt">–</td><td class="n opt">–</td><td class="n">Masih buka</td>@endif</tr>@endforeach</x-tabel></section>
  @if ($owner)<section class="card"><h2>Riwayat tindakan</h2><x-tabel :ada="$logs->isNotEmpty()" kosong="Belum ada."><x-slot:head><th>Tindakan</th><th class="opt">Oleh</th><th class="n">Waktu</th></x-slot:head>
    @foreach ($logs as $l)<tr><td class="wrap">{{ $l->action }}<small>{{ $l->detail }}</small></td><td class="opt">{{ $l->user->name ?? 'Sistem' }}</td><td class="n">{{ $l->created_at->translatedFormat('j M, H.i') }}</td></tr>@endforeach</x-tabel></section>@endif
</div>
@endsection
