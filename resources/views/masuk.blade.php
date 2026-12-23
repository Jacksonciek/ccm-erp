@extends('layouts.dasar')
@section('title', 'Masuk')
@section('body')
<div class="stage"><div class="bg"></div><main class="view enter" id="view" style="inset:0;padding:2rem"><div class="login">
<form class="card" method="post" action="/masuk">@csrf
  <h2>Masuk ke {{ config('app.name') }}</h2>
  <label class="f">Email<input type="email" name="email" autocomplete="username" value="{{ old('email') }}" required autofocus></label>
  <label class="f">Kata sandi<input type="password" name="password" autocomplete="current-password" required></label>
  <label class="check"><input type="checkbox" name="remember" value="1"> Tetap masuk di perangkat ini</label>
  <p class="err" role="alert">{{ $errors->first() }}</p>
  <button class="btn main">Masuk</button>
  @if ($demo)
  <div class="demo"><p class="hint">Data contoh, langsung coba sebagai:</p>
    <div class="trio">@foreach (config('ccm.roles') as $role => $name)<button class="btn sm" formaction="/masuk/demo/{{ $role }}" formnovalidate>{{ $name }}</button>@endforeach</div></div>
  @endif
</form></div></main></div>
@endsection
