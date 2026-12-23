@props(['v'])
@php($v = (int) round($v))
<td {{ $attributes->class(['n']) }} data-v="{{ $v }}">{{ Fmt::acct($v) }}</td>
