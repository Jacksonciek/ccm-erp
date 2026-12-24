@echo off
rem Menjalankan CCM ERP di komputer ini.
rem   jalankan.bat              -> http://localhost:8000
rem   jalankan.bat 9000         -> port lain
rem   jalankan.bat 8000 0.0.0.0 -> bisa dibuka HP dan tablet di Wi-Fi yang sama
setlocal
cd /d "%~dp0"
set PORT=%1
if "%PORT%"=="" set PORT=8000
set HOST=%2
if "%HOST%"=="" set HOST=localhost
rem Ditaruh di depan: entri PATH yang rusak membuat semua sesudahnya tidak terbaca.
set "PATH=%USERPROFILE%\.cargo\bin;%PATH%"

rem Bagian ini hanya bekerja saat pertama kali dijalankan.
if not exist vendor (
  call composer install || exit /b 1
)
if not exist engine\target\release\ccm-engine.exe (
  echo Membangun mesin akuntansi Rust, cukup sekali...
  cargo build --release --manifest-path engine\Cargo.toml || exit /b 1
)
if not exist .env (
  copy .env.example .env >nul
  php artisan key:generate || exit /b 1
  if not exist database\database.sqlite (
    type nul > database\database.sqlite
    php artisan ccm:demo --force || exit /b 1
  )
)
rem Menambah tabel baru setelah aplikasi diperbarui; data lama tidak disentuh.
php artisan migrate --force || exit /b 1
echo Buka http://localhost:%PORT%  (Ctrl+C untuk berhenti)
cd public
rem opcache menyimpan hasil terjemahan PHP di memori supaya halaman terbuka cepat.
php -d zend_extension=opcache -d opcache.enable=1 -S %HOST%:%PORT% ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
