@php
    $i = $r['income']; $units = config('ccm.units');
    $line = fn ($label, $f, $cls = '') => view('laporan.baris', ['label' => $label, 'cls' => $cls, 'values' => [$f($i), ...array_map(fn ($u) => $f($r['units'][$u]), array_keys($units))]]);
    $group = function ($type) use ($accounts, $i, $line) {
        foreach ($accounts as $code => $a) {
            if ($a['type'] === $type && ($i['acc'][$code] ?? 0)) {
                echo $line($a['name'], fn ($x) => $x['acc'][$code] ?? 0);
            }
        }
    };
@endphp
<section class="card" data-report><div class="x"><table><thead><tr><th>Akun</th><th class="n">Total</th>@foreach ($units as $u)<th class="n">{{ $u }}</th>@endforeach</tr></thead><tbody>
  <tr class="group"><td>Pendapatan</td></tr>@php($group('pendapatan')){{ $line('Total pendapatan', fn ($x) => $x['revenue'], 'sum') }}
  <tr class="group"><td>Harga pokok penjualan</td></tr>@php($group('hpp')){{ $line('Laba kotor', fn ($x) => $x['gross'], 'sum') }}
  <tr class="group"><td>Biaya operasional</td></tr>@php($group('beban')){{ $line('Total biaya', fn ($x) => $x['beban'], 'sum') }}
  {{ $line($i['net'] < 0 ? 'Rugi bersih' : 'Laba bersih', fn ($x) => $x['net'], 'grand') }}
</tbody></table></div><p class="hint" style="margin-top:1.4rem">Angka dalam kurung berarti minus. Kolom Umum berisi biaya bersama yang tidak dibagi ke usaha tertentu.</p></section>
