# CCM ERP

Kasir, stok, pembelian, sewa, gaji, dan pembukuan berpasangan untuk Edu Creative, Nasimura, Boothcin, dan penyewa ruangan. Dibuat dengan **Laravel 12** (halaman, login, database) dan **Rust** (semua hitungan akuntansi).

| Dokumen | Isinya |
|---|---|
| [BELAJAR.md](BELAJAR.md) | Cara membuatnya sendiri, langkah demi langkah |
| [RISIKO.md](RISIKO.md) | Keadaan terburuk, pengamannya, dan yang harus dilakukan |

## Menjalankan

Butuh PHP 8.2+, Composer, dan Rust. Di Windows cukup satu perintah:

```powershell
.\jalankan.bat
```

Buka `http://localhost:8000`. Pertama kali agak lama, karena ia memasang paket, membangun mesin Rust, dan mengisi data contoh.

Supaya bisa dibuka dari HP dan tablet di Wi-Fi yang sama:

```powershell
.\jalankan.bat 8000 0.0.0.0
```

Lalu buka `http://IP-KOMPUTER:8000` di HP. IP-nya terlihat dari `ipconfig`.

Di halaman masuk ada tombol cepat untuk tiga peran contoh:

| Peran | Bisa |
|---|---|
| Kasir | Menjual dan melihat stok, setelah membuka shift |
| Admin | Semua transaksi, laporan, dan proyeksi |
| Pemilik | Semuanya, termasuk membatalkan transaksi, tutup buku, pengguna, dan cadangan |

## Pindah ke data asli

**Semua angka sekarang adalah contoh buatan.** Untuk mulai dengan data asli:

1. Ubah `.env`. Tulis alamat database **lengkap**, dan jangan memakai berkas data contoh:

   ```ini
   APP_ENV=production
   APP_DEBUG=false
   CCM_DEMO=false
   DB_DATABASE="D:/GitHub/ccm-erp/database/data-asli.sqlite"
   CCM_BACKUP_COPY="G:/My Drive/cadangan-ccm"
   ```

   `CCM_BACKUP_COPY` adalah folder kedua untuk cadangan, misalnya Google Drive atau flashdisk.

2. Buat databasenya:

   ```powershell
   New-Item database/data-asli.sqlite
   ```

   ```powershell
   php artisan migrate --force
   ```

3. Buat akun pemilik. Perintah yang sama dipakai kalau lupa kata sandi:

   ```powershell
   php artisan ccm:pemilik
   ```

4. Masuk, lalu isi berurutan: setor modal (**Kas & biaya**), pemasok, barang dan bahan beserta stok awalnya, menu dan resep, penyewa, karyawan, lalu akun kasir.

Setelah `CCM_DEMO=false`, tombol masuk cepat hilang, akun contoh tidak bisa dipakai, dan perintah data contoh ditolak.

## Perintah

| Perintah | Gunanya |
|---|---|
| `php artisan ccm:periksa` | Menghitung ulang seluruh buku dari transaksi pertama |
| `php artisan ccm:cadangkan` | Membuat cadangan |
| `php artisan ccm:pulihkan` | Mengembalikan data dari cadangan |
| `php artisan ccm:pemilik` | Membuat akun pemilik atau mengganti kata sandinya |
| `php artisan ccm:demo` | Mengulang data contoh (hanya mode demo) |
| `php artisan schedule:work` | Cadangan otomatis 22.30 dan pemeriksaan 23.00, selama jendelanya terbuka |
| `php artisan test` | Tes Laravel |
| `cargo test --release --manifest-path engine/Cargo.toml` | Tes mesin Rust |

Cadangan juga dibuat otomatis setiap kasir menutup shift.

## Batasan yang perlu diketahui

- Belum menghitung pajak (PPN, PPh). Periksa laporannya dengan akuntan sebelum dipakai untuk urusan resmi.
- Databasenya SQLite, satu berkas di komputer ini. Migrasinya disiapkan juga untuk PostgreSQL (termasuk Supabase) dan MySQL, tetapi **belum pernah diuji** di sana, dan cadangan bawaan hanya untuk SQLite.
- `jalankan.bat` memakai server bawaan PHP yang melayani satu permintaan pada satu waktu. Untuk toko dengan banyak perangkat atau akses dari internet, pakai Apache atau hosting dengan HTTPS.
- Menjual saat internet putus: selama halaman kasir tetap terbuka, penjualan tersimpan di perangkat. Membuka ulang halaman kasir tanpa koneksi hanya bisa lewat HTTPS atau `localhost`, karena aturan browser.
- Efek pembiasan kaca hanya tampil di Chrome dan Edge. Browser lain menampilkan kaca buram biasa.
- Belum dicoba di HP fisik, baru lewat ukuran layar HP di browser.

Versi lama tanpa server ada di [arsip/demo-statis](arsip/demo-statis).
