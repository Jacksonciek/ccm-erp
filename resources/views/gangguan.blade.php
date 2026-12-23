@extends('layouts.dasar')
@section('title', 'Gangguan')
@section('body')
<div class="stage"><div class="bg"></div><main class="view" id="view" style="inset:0;padding:2rem"><div class="login"><section class="card">
  <h2>{{ $judul ?? 'Ada gangguan' }}</h2><p>{{ $message }}</p>
  <div class="act"><a class="btn main" href="/">Muat lagi</a></div>
</section></div></main></div>
@endsection
