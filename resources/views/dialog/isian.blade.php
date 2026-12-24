@php
    $value = fn ($f, $v) => $v === null || $v === '' ? '' : match ($f['type'] ?? 'text') { 'money' => $v ? Fmt::id($v) : '', 'num' => is_string($v) ? $v : Fmt::input($v), default => $v };
    $control = fn ($f, $name, $v = null, $label = false) => view('dialog.kolom', ['f' => $f, 'name' => $name, 'v' => $value($f, $v ?? $f['value'] ?? null), 'label' => $label]);
@endphp
<x-dialog :judul="$form->title" :lebar="$form->wide">
<form id="form" class="db" style="padding:0" method="post" action="{{ $action }}" novalidate @if ($form->live) data-live="{{ $form->live }}" data-info="{{ json_encode($form->data) }}" @endif>
  <input type="hidden" name="_key" value="{{ $key }}">
  @if ($form->intro)<p class="muted">{{ $form->intro }}</p>@endif
  <div class="fields {{ $form->grid }}">@foreach ($form->fields as $f)
    @if (($f['type'] ?? '') === 'rows')
    <div class="full rows" data-rows="{{ $f['name'] }}" style="--cols:{{ $f['widths'] }}"><div class="rowhead">@foreach ($f['cols'] as $c)<span>{{ $c['label'] }}</span>@endforeach</div>
      <div class="rows" data-lines>@foreach (($f['value'] ?? null) ?: [[]] as $i => $row)<div class="rowline">@foreach ($f['cols'] as $c){{ $control($c, "{$f['name']}[$i][{$c['name']}]", $row[$c['name']] ?? null, true) }}@endforeach<button type="button" class="rm" data-act="rowDel" aria-label="Hapus baris"><x-ikon n="x"/></button></div>@endforeach</div>
      <div><button type="button" class="btn sm" data-act="rowAdd"><x-ikon n="plus"/>Tambah baris</button></div></div>
    @elseif (($f['type'] ?? '') === 'lines')
    <div class="full"><x-tabel :ada="(bool) $f['items']" kosong="Semua barangnya sudah selesai."><x-slot:head><th>Barang</th><th class="n">Sisa</th><th class="n">Jumlah</th></x-slot:head>
      @foreach ($f['items'] as $id => $x)<tr><td>{{ $x['label'] }}</td><td class="n">{{ Fmt::qty($x['max']) }} {{ $x['uom'] }}</td><td class="n"><input class="small" name="{{ $f['name'] }}[{{ $id }}]" inputmode="decimal" autocomplete="off" value="{{ ($f['fill'] ?? false) ? Fmt::input($x['max']) : '' }}" placeholder="0" data-unit="{{ $x['unit'] }}" aria-label="Jumlah {{ $x['label'] }}"></td></tr>@endforeach</x-tabel></div>
    @else
    <label class="f {{ ($f['full'] ?? false) ? 'full' : '' }}">{{ $f['label'] }}{{ $control($f, $f['name']) }}@isset($f['hint'])<span class="hint">{{ $f['hint'] }}</span>@endisset</label>
    @endif
  @endforeach</div>
  <div id="live"></div><p class="err" role="alert"></p>
  <div class="act"><button type="button" class="btn" data-act="close">Batal</button><button class="btn main">{{ $form->submit }}</button></div>
</form></x-dialog>
