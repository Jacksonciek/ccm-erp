@props(['judul', 'lebar' => false])
<div class="dh" @if ($lebar) data-wide @endif><h2 id="dlg-title">{{ $judul }}</h2><button type="button" class="tool still" data-act="close" aria-label="Tutup"><x-ikon n="x"/></button></div>
<div class="db">{{ $slot }}</div>
