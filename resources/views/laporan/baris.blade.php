<tr class="{{ $cls ?? '' }}"><td>{{ $label }}</td>@foreach ($values as $v)<x-angka :v="$v"/>@endforeach</tr>
