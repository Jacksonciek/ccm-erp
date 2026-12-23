<section class="card" data-report><div class="bar"><h2>{{ Fmt::id($list->total()) }} transaksi</h2><x-tanda :ok="(int) $sum->d === (int) $sum->c">Debit {{ Fmt::rp($sum->d) }} · Kredit {{ Fmt::rp($sum->c) }}</x-tanda></div>
  <x-tabel :ada="$list->isNotEmpty()" kosong="Tidak ada transaksi pada periode ini."><x-slot:head><th>Transaksi & akun</th><th class="opt">Usaha</th><th class="n">Debit</th><th class="n">Kredit</th></x-slot:head>
    @foreach ($list as $e)
    <tr class="group {{ $e->reversal || $e->reversal_of ? 'void' : '' }}"><td colspan="4"><x-transaksi :e="$e"/><small>{{ Fmt::date($e->date) }} · {{ $e->number() }} · {{ $e->kindName() }}{{ $e->reversal ? ' · dibatalkan' : '' }}</small></td></tr>
    @foreach ($e->lines->sortByDesc(fn ($l) => $l->d > 0) as $l)<tr class="line {{ $l->c ? 'credit' : '' }}"><td class="acc">{{ $l->acc }} {{ $accounts[$l->acc]['name'] }}</td><td class="opt">{{ config('ccm.units')[$l->biz] }}</td><x-angka :v="$l->d"/><x-angka :v="$l->c"/></tr>@endforeach
    @endforeach
  </x-tabel>{{ $list->links('partials.halaman') }}</section>
