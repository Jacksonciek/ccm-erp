@props(['ok'])
<span class="tag {{ $ok ? 'up' : 'down' }}"><x-ikon :n="$ok ? 'check' : 'warn'"/>{{ $slot }}</span>
