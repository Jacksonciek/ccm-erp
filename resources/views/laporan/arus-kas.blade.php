@php($f = $r['cashflow'])
<section class="card" data-report><div class="x"><table><thead><tr><th>Arus kas & bank</th><th class="n">Rupiah</th></tr></thead><tbody>
  @include('laporan.baris', ['label' => 'Saldo awal', 'values' => [$f['open']], 'cls' => 'sum'])
  @foreach (['operasi' => 'Operasional', 'investasi' => 'Investasi', 'pendanaan' => 'Pendanaan'] as $k => $name)
  <tr class="group"><td>{{ $name }}</td><td></td></tr>
  @foreach ($f['sections'][$k] ?? [] as $l => $v)@include('laporan.baris', ['label' => $l, 'values' => [$v]])@endforeach
  @include('laporan.baris', ['label' => 'Kas bersih '.strtolower($name), 'values' => [array_sum($f['sections'][$k] ?? [])], 'cls' => 'sum'])
  @endforeach
  @include('laporan.baris', ['label' => 'Perubahan kas', 'values' => [$f['net']], 'cls' => 'sum'])
  @include('laporan.baris', ['label' => 'Saldo akhir', 'values' => [$f['close']], 'cls' => 'grand'])
</tbody></table></div></section>
