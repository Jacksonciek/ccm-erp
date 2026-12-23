<section class="card" data-report><div class="bar"><h2>{{ $code }} {{ $accounts[$code]['name'] }}</h2><select data-query="akun" aria-label="Akun">@foreach ($accounts as $c => $a)<option value="{{ $c }}" @selected($c === $code)>{{ $c }} {{ $a['name'] }}</option>@endforeach</select></div>
  <div class="x"><table><thead><tr><th>Transaksi</th><th class="opt">Tanggal</th><th class="n">Debit</th><th class="n">Kredit</th><th class="n">Saldo</th></tr></thead><tbody>
    <tr class="sum"><td>Saldo awal</td><td class="opt"></td><td></td><td></td><x-angka :v="$sign * $trial['open']"/></tr>
    @foreach ($lines as $l)<tr><td><x-transaksi :e="$l->entry"/><small>{{ $l->entry->number() }}</small></td><td class="opt">{{ Fmt::date($l->entry->date) }}</td><x-angka :v="$l->d"/><x-angka :v="$l->c"/><x-angka :v="$l->balance"/></tr>@endforeach
    <tr class="grand"><td>Saldo akhir</td><td class="opt"></td><x-angka :v="$trial['d']"/><x-angka :v="$trial['c']"/><x-angka :v="$sign * $trial['close']"/></tr></tbody></table></div>
  @if ($lines->count() === 2000)<p class="hint" style="margin-top:1.4rem">Menampilkan 2.000 baris pertama. Pilih satu bulan untuk melihat semuanya.</p>@endif</section>
