<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#04121b">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@hasSection('title')@yield('title') · @endif{{ config('app.name') }}</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='12' fill='%23123a44'/%3E%3Cpath d='M9 16q5.5-5 11 0t11 0M9 23q5.5-5 11 0t11 0' fill='none' stroke='%23fff' stroke-width='2.5' stroke-linecap='round'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ Aset::url('css/style.css') }}">
<script src="{{ Aset::url('js/awal.js') }}"></script>
</head>
<body>
@include('partials.ikon')
@yield('body')
<dialog id="dlg" aria-labelledby="dlg-title"></dialog>
<div id="tip" role="tooltip" hidden></div>
<div id="toast" role="status" aria-live="polite" data-flash="{{ session('toast') }}"></div>
@foreach (['js/vendor/gsap.min.js', 'js/vendor/ScrollTrigger.min.js', 'js/motion.js', 'js/app.js', 'js/glass.js'] as $src)
<script src="{{ Aset::url($src) }}" defer></script>
@endforeach
@stack('scripts')
</body>
</html>
