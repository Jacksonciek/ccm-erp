@php($type = $f['type'] ?? 'text')
@if ($type === 'select')
<select name="{{ $name }}" @if ($label) aria-label="{{ $f['label'] }}" @endif>@foreach ($f['options'] as $k => $text)<option value="{{ $k }}" @selected((string) $k === (string) $v)>{{ $text }}</option>@endforeach</select>
@elseif (in_array($type, ['money', 'num', 'decimal'], true))
<input name="{{ $name }}" @if ($type === 'money') data-money inputmode="numeric" @else inputmode="decimal" @endif autocomplete="off" value="{{ $v }}" placeholder="{{ $f['placeholder'] ?? '0' }}" @if ($label) aria-label="{{ $f['label'] }}" @endif>
@else
<input name="{{ $name }}" type="{{ $type }}" value="{{ $v }}" placeholder="{{ $f['placeholder'] ?? '' }}" @if ($type === 'date' && ! ($f['future'] ?? false)) max="{{ today()->toDateString() }}" @endif @if ($type === 'password') autocomplete="new-password" @endif>
@endif
