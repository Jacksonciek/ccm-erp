@props(['base', 'list', 'now' => '', 'query' => ''])
<nav class="tabs" aria-label="Bagian">@foreach ($list as $k => $label)<a href="{{ $base.($k ? "/$k" : '').($query ? "?$query" : '') }}" @if ($k === ($now ?? '')) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
