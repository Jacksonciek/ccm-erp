@php($d = $e->details()) @php($lines = json_decode($e->meta, true)) @php($gross = 0)
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Struk {{ $e->number() }}</title><link rel="stylesheet" href="{{ Aset::url('css/struk.css') }}"></head>
<body><main><h1>{{ config('app.name') }}</h1><p>{{ $e->number() }}<br>{{ Fmt::date($e->date) }}, {{ $e->created_at->format('H.i') }}<br>Kasir: {{ $e->user->name ?? '-' }}</p>
@if ($e->reversal)<p><b>DIBATALKAN</b></p>@endif
<table>@foreach ($d as $x)<tr><td>{{ $items[$x['item_id']]->name }}<br><small>{{ Fmt::qty($x['qty']) }} {{ $items[$x['item_id']]->uom }}</small></td><td>{{ Fmt::id($x['net']) }}</td></tr>@endforeach
<tr class="total"><td>Total</td><td>{{ Fmt::rp($e->cash) }}</td></tr></table>
<p>{{ $e->lines->contains(fn ($l) => $l->acc === '1-1100') ? 'Tunai' : 'QRIS / transfer' }}</p><p>Terima kasih</p><button type="button" id="cetak">Cetak</button></main><script src="{{ Aset::url('js/struk.js') }}" defer></script></body></html>
