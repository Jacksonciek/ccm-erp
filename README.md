# CCM ERP

Kasir, stok, pembelian, sewa, jadwal karyawan, gaji, dan pembukuan berpasangan untuk Edu Creative, Nasimura, Boothcin, dan penyewa ruangan. Dibuat dengan **Laravel 12** (halaman, login, database) dan **Rust** (semua hitungan akuntansi).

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
| Kasir | Menjual setelah membuka shift, melihat stok dan jadwal |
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

4. Masuk, lalu isi berurutan: setor modal (**Kas & biaya**), pemasok, barang dan bahan beserta stok awalnya, menu dan resep, penyewa, karyawan, lalu akun kasir. Toko dan jadwal karyawan diisi di menu **Jadwal**.

Setelah `CCM_DEMO=false`, tombol masuk cepat hilang, akun contoh tidak bisa dipakai, dan perintah data contoh ditolak.

## Jadwal karyawan

Menu **Jadwal** menunjukkan siapa masuk di toko mana, siapa cuti, dan siapa benar-benar hadir.

1. Ketuk nama toko untuk mengisi jam masuk dan pulang karyawannya. Edu Creative, Nasimura, dan Boothcin sudah ada; cabang lain lewat **Tambah toko**.
2. **Susun jadwal**: pilih karyawan, lalu toko atau libur untuk tiap hari. Polanya diulang tiap minggu sampai tanggal terakhir. Jamnya mengikuti jam toko, kecuali Anda isi sendiri, misalnya untuk giliran sore.
3. **Cuti, izin & sakit**: pilih orang dan tanggalnya. Cuti mengurangi jatah, hari libur tidak dihitung.
4. **Absen hari ini**: yang sudah waktunya masuk terisi "Hadir" dengan jam menurut jadwal, tinggal ubah yang berbeda. Buka lagi saat toko tutup untuk mengisi jam pulang.

Jatah cuti awalnya 12 hari per tahun dan bisa diubah per orang di **Operasi > Gaji**, lewat nama karyawannya. Rekap absen, jumlah jam kerja, dan keterlambatan muncul saat gaji dibayar, tetapi potongannya tetap Anda yang menentukan.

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
- Jadwal hanya mencatat satu toko dan satu giliran per orang per hari, dan belum bisa giliran yang melewati tengah malam. Jam kerja dihitung termasuk istirahat. Absen diisi admin atau pemilik; karyawan belum bisa mengabsen sendiri.
- Efek pembiasan kaca hanya tampil di Chrome dan Edge. Browser lain menampilkan kaca buram biasa.
- Belum dicoba di HP fisik, baru lewat ukuran layar HP di browser.

Versi lama tanpa server ada di [arsip/demo-statis](arsip/demo-statis).
