@php($s = $r['sheet'])
@php($list = fn ($type) => array_filter($accounts, fn ($a) => $a['type'] === $type && ($s['acc'][$a['code']] ?? 0)))
<div data-report class="right">
  <section class="card balance {{ $s['diff'] ? 'down' : 'up' }}"><x-ikon :n="$s['diff'] ? 'warn' : 'check'"/><span>{{ $s['diff'] ? 'Selisih '.Fmt::rp($s['diff']) : 'Seimbang' }} per {{ Fmt::date($until) }}: aset {{ Fmt::rp($s['assets']) }} = kewajiban + modal {{ Fmt::rp($s['liabilities'] + $s['equity']) }}</span></section>
  <div class="two"><section class="card"><h2>Aset</h2><table><tbody>
    @foreach ($list('aset') as $c => $a)@include('laporan.baris', ['label' => $a['name'], 'values' => [$s['acc'][$c]]])@endforeach
    @include('laporan.baris', ['label' => 'Total aset', 'values' => [$s['assets']], 'cls' => 'grand'])</tbody></table></section>
  <section class="card"><h2>Kewajiban & modal</h2><table><tbody>
    <tr class="group"><td>Kewajiban</td><td></td></tr>
    @foreach ($list('kewajiban') as $c => $a)@include('laporan.baris', ['label' => $a['name'], 'values' => [$s['acc'][$c]]])@endforeach
    @include('laporan.baris', ['label' => 'Total kewajiban', 'values' => [$s['liabilities']], 'cls' => 'sum'])
    <tr class="group"><td>Modal</td><td></td></tr>
    @foreach ($list('modal') as $c => $a)@include('laporan.baris', ['label' => $a['name'], 'values' => [$s['acc'][$c]]])@endforeach
    @if ($s['retained'])@include('laporan.baris', ['label' => 'Laba ditahan tahun lalu', 'values' => [$s['retained']]])@endif
    @include('laporan.baris', ['label' => 'Laba berjalan '.substr($until, 0, 4), 'values' => [$s['current']]])
    @include('laporan.baris', ['label' => 'Total modal', 'values' => [$s['equity']], 'cls' => 'sum'])
    @include('laporan.baris', ['label' => 'Total kewajiban + modal', 'values' => [$s['liabilities'] + $s['equity']], 'cls' => 'grand'])
  </tbody></table></section></div>
</div>
