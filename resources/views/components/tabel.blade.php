@props(['ada' => true, 'kosong' => 'Belum ada data.'])
@if ($ada)
<div class="x"><table><thead><tr>{{ $head }}</tr></thead><tbody>{{ $slot }}</tbody></table></div>
@else
<p class="empty">{{ $kosong }}</p>
@endif
