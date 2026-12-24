# Belajar membuat ERP dengan Laravel + Rust

Panduan ini punya dua bagian:

1. **Bagian A: buat sendiri dari nol.** Kasir mini: satu halaman, satu tombol jual, jurnal seimbang. Kecil, tetapi polanya sama persis dengan aplikasi ini.
2. **Bagian B: bedah aplikasi yang asli.** Tiap pengaman dijelaskan, ditunjukkan berkasnya, lalu ada latihannya.

Kerjakan Bagian A dulu. Setelah itu Bagian B jauh lebih mudah dibaca.

---

## Gambaran besarnya

```
Browser  ──►  Laravel (PHP)  ──►  Rust
              login, halaman,      hitung stok, HPP, jurnal
              database, kunci      "boleh" atau "ditolak"
              ▲                    │
              └──── JSON ──────────┘
```

| Tugas | Siapa | Alasannya |
|---|---|---|
| Halaman, login, peran, validasi isian | Laravel | Semuanya sudah tersedia dan matang |
| Menyimpan ke database | Laravel | Transaksi dan kunci database mudah dipakai |
| Aturan uang dan stok | Rust | Kompilernya memaksa semua kemungkinan ditangani, dan angka yang meluap menghentikan proses |

Tiga aturan yang tidak pernah dilanggar:

1. **Rust tidak pernah menyentuh database.** Ia menerima JSON, menghitung, lalu menjawab JSON. Karena itu ia mudah diuji.
2. **Laravel tidak pernah menghitung jurnal sendiri.** Kalau ada dua tempat yang menghitung, suatu hari hasilnya berbeda.
3. **Kalau ragu, jangan simpan.** Mesin Rust mati berarti transaksi ditolak, bukan disimpan setengah.

---

# Bagian A: kasir mini dari nol

## 1. Pasang alatnya

| Alat | Cara pasang di Windows | Cek |
|---|---|---|
| PHP 8.2 ke atas | [XAMPP](https://www.apachefriends.org) | `php -v` |
| Composer | [getcomposer.org](https://getcomposer.org/download/) | `composer -V` |
| Rust | `winget install Rustlang.Rustup` | `cargo -V` |

Di komputer ini ketiganya sudah terpasang. Kalau `cargo` tidak dikenali, tutup terminal lalu buka lagi.

## 2. Buat proyeknya

```powershell
composer create-project laravel/laravel:^12.0 toko-mini
```

```powershell
cd toko-mini
```

```powershell
cargo new engine --name toko-engine
```

Sekarang ada satu folder Laravel dengan folder `engine` berisi Rust di dalamnya.

## 3. Rust secukupnya

Lima hal ini cukup untuk membaca seluruh mesin di aplikasi ini.

| Tulisan | Artinya |
|---|---|
| `struct Jual { stok: i64 }` | Bentuk data. `i64` = bilangan bulat besar |
| `Result<Hasil, String>` | Fungsi ini menghasilkan `Ok(hasil)` **atau** `Err(alasan)` |
| `?` | "Kalau gagal, berhenti di sini dan teruskan alasannya" |
| `match` | Seperti `switch`, tetapi kompiler menolak kalau ada kemungkinan yang terlewat |
| `&` | Meminjam data untuk dibaca, tanpa mengambil alih |

**Uang selalu bilangan bulat.** Di hampir semua bahasa, `0.1 + 0.2` menghasilkan `0.30000000000000004`. Dalam pembukuan, selisih sekecil itu membuat neraca tidak seimbang.

## 4. Mesin Rust

**`engine/Cargo.toml`**

```toml
[package]
name = "toko-engine"
version = "0.1.0"
edition = "2021"

[dependencies]
serde = { version = "1", features = ["derive"] }
serde_json = "1"

[profile.release]
overflow-checks = true
```

`overflow-checks` membuat program berhenti kalau angkanya melebihi batas. Tanpa itu, versi release diam-diam menghasilkan angka yang salah.

**`engine/src/main.rs`**

```rust
use serde::{Deserialize, Serialize};
use std::process::ExitCode;

/// Yang dikirim Laravel. `modal` adalah nilai seluruh stok, bukan per buah.
#[derive(Deserialize)]
struct Jual {
    stok: i64,
    modal: i64,
    harga: i64,
    jumlah: i64,
}

#[derive(Serialize)]
struct Baris {
    akun: &'static str,
    debit: i64,
    kredit: i64,
}

#[derive(Serialize)]
struct Hasil {
    baris: Vec<Baris>,
    stok: i64,
    modal: i64,
}

fn jual(p: &Jual) -> Result<Hasil, String> {
    if p.jumlah <= 0 {
        return Err("Jumlah harus lebih dari 0.".into());
    }
    if p.jumlah > p.stok {
        return Err(format!("Stok tidak cukup. Tersisa {}.", p.stok));
    }
    let omzet = p.harga * p.jumlah;
    // Barang terakhir membawa seluruh sisa modal, supaya tidak ada rupiah yang tertinggal.
    let hpp = if p.jumlah == p.stok { p.modal } else { p.modal * p.jumlah / p.stok };
    let baris = vec![
        Baris { akun: "Kas", debit: omzet, kredit: 0 },
        Baris { akun: "HPP", debit: hpp, kredit: 0 },
        Baris { akun: "Penjualan", debit: 0, kredit: omzet },
        Baris { akun: "Persediaan", debit: 0, kredit: hpp },
    ];
    seimbang(&baris)?;
    Ok(Hasil { baris, stok: p.stok - p.jumlah, modal: p.modal - hpp })
}

fn seimbang(baris: &[Baris]) -> Result<(), String> {
    let debit: i64 = baris.iter().map(|b| b.debit).sum();
    let kredit: i64 = baris.iter().map(|b| b.kredit).sum();
    if debit != kredit {
        return Err(format!("Jurnal tidak seimbang: debit {debit}, kredit {kredit}."));
    }
    Ok(())
}

/// Kode keluar: 0 = berhasil, 1 = ditolak aturan, 2 = kerusakan teknis.
fn main() -> ExitCode {
    let masukan: Jual = match serde_json::from_reader(std::io::stdin().lock()) {
        Ok(v) => v,
        Err(e) => {
            eprintln!("Masukan tidak terbaca: {e}");
            return ExitCode::from(2);
        }
    };
    match jual(&masukan) {
        Ok(hasil) => {
            println!("{}", serde_json::to_string(&hasil).unwrap());
            ExitCode::SUCCESS
        }
        Err(alasan) => {
            println!("{}", serde_json::json!({ "error": alasan }));
            ExitCode::from(1)
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn hpp_dihitung_dari_modal_rata_rata() {
        let h = jual(&Jual { stok: 10, modal: 500_000, harga: 80_000, jumlah: 2 }).unwrap();
        assert_eq!((h.stok, h.modal), (8, 400_000));
    }

    #[test]
    fn stok_habis_berarti_modal_juga_habis() {
        // 100.000 / 3 tidak bulat. Setelah semua terjual, sisanya tetap harus nol.
        let a = jual(&Jual { stok: 3, modal: 100_000, harga: 50_000, jumlah: 1 }).unwrap();
        let b = jual(&Jual { stok: a.stok, modal: a.modal, harga: 50_000, jumlah: 2 }).unwrap();
        assert_eq!((b.stok, b.modal), (0, 0));
    }

    #[test]
    fn tidak_bisa_menjual_melebihi_stok() {
        assert!(jual(&Jual { stok: 1, modal: 1, harga: 1, jumlah: 2 }).is_err());
    }
}
```

Uji dan bangun:

```powershell
cargo test --manifest-path engine/Cargo.toml
```

```powershell
cargo build --release --manifest-path engine/Cargo.toml
```

Coba langsung tanpa Laravel:

```powershell
'{"stok":10,"modal":500000,"harga":80000,"jumlah":2}' | engine\target\release\toko-engine.exe
```

Hasilnya empat baris jurnal. Total debit 260.000 dan total kredit 260.000.

> **Kenapa penjualan punya empat baris?** Ada dua kejadian sekaligus: uang masuk (Kas dan Penjualan), dan barang keluar (HPP dan Persediaan). Kasir biasa hanya mencatat yang pertama, makanya neracanya tidak pernah pas.

## 5. Jembatan Laravel ke Rust

**`app/Mesin.php`**

```php
<?php

namespace App;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class Mesin
{
    public static function jual(array $data): array
    {
        $berkas = base_path('engine/target/release/toko-engine'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : ''));
        $proses = Process::timeout(10)->input(json_encode($data))->run([$berkas]);
        $hasil = json_decode($proses->output(), true);

        if ($proses->exitCode() === 1 && isset($hasil['error'])) {
            throw new Ditolak($hasil['error']);   // salah pengguna: tampilkan alasannya
        }
        if ($proses->failed() || ! is_array($hasil)) {
            throw new RuntimeException('Mesin gagal: '.$proses->errorOutput());   // salah sistem: catat di log
        }

        return $hasil;
    }
}
```

**`app/Ditolak.php`**

```php
<?php

namespace App;

class Ditolak extends \Exception {}
```

Bedakan dua jenis kegagalan ini sejak awal. "Stok tidak cukup" perlu dibaca kasir. "Mesin tidak ditemukan" perlu dibaca Anda.

## 6. Tabel database

**`database/migrations/2026_01_01_000001_buat_toko.php`**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barang', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->bigInteger('harga');
            $t->bigInteger('stok');
            $t->bigInteger('modal');
        });
        Schema::create('transaksi', function (Blueprint $t) {
            $t->id();
            $t->uuid('kunci')->unique();   // tombol ditekan dua kali = tetap satu transaksi
            $t->string('catatan');
            $t->timestamp('dibuat')->useCurrent();
        });
        Schema::create('jurnal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transaksi_id')->constrained('transaksi');
            $t->string('akun');
            $t->bigInteger('debit');
            $t->bigInteger('kredit');
        });
        DB::table('barang')->insert(['nama' => 'Puzzle Kayu', 'harga' => 80000, 'stok' => 10, 'modal' => 500000]);
    }
};
```

## 7. Bagian terpenting: menyimpan

**`app/Penjualan.php`**

```php
<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Penjualan
{
    public static function simpan(string $kunci, int $barangId, int $jumlah): int
    {
        return DB::transaction(function () use ($kunci, $barangId, $jumlah) {
            // 1. Kunci barangnya, supaya kasir lain menunggu.
            $barang = DB::table('barang')->where('id', $barangId)->lockForUpdate()->first() ?? throw new Ditolak('Barang tidak ada.');

            // 2. Sudah pernah tersimpan? Kembalikan yang lama.
            if ($lama = DB::table('transaksi')->where('kunci', $kunci)->value('id')) {
                return $lama;
            }

            // 3. Harga dan stok diambil dari database, tidak pernah dari browser.
            $hasil = Mesin::jual(['stok' => $barang->stok, 'modal' => $barang->modal, 'harga' => $barang->harga, 'jumlah' => $jumlah]);

            // 4. Simpan semuanya. Satu saja gagal, semuanya batal.
            $id = DB::table('transaksi')->insertGetId(['kunci' => $kunci, 'catatan' => "Jual $jumlah $barang->nama"]);
            DB::table('jurnal')->insert(array_map(fn ($b) => ['transaksi_id' => $id] + $b, $hasil['baris']));
            DB::table('barang')->where('id', $barangId)->update(['stok' => $hasil['stok'], 'modal' => $hasil['modal']]);

            return $id;
        }, attempts: 3);
    }
}
```

Baca keempat nomornya sampai paham. **Inilah inti semua aplikasi uang.** Sisanya hanya tampilan.

## 8. Halaman

**`routes/web.php`**

```php
<?php

use App\Ditolak;
use App\Penjualan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', fn () => view('toko', [
    'barang' => DB::table('barang')->get(),
    'jurnal' => DB::table('jurnal')->orderByDesc('id')->limit(40)->get(),
    'saldo' => DB::table('jurnal')->selectRaw('coalesce(sum(debit),0) as d, coalesce(sum(kredit),0) as k')->first(),
    'kunci' => (string) Str::uuid(),
]));

Route::post('/jual', function (Request $r) {
    $isi = $r->validate(['kunci' => 'required|uuid', 'barang' => 'required|integer', 'jumlah' => 'required|integer|min:1']);
    try {
        Penjualan::simpan($isi['kunci'], (int) $isi['barang'], (int) $isi['jumlah']);
    } catch (Ditolak $e) {
        return redirect('/')->withErrors($e->getMessage());
    }

    return redirect('/');
});
```

**`resources/views/toko.blade.php`**

```blade
<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Toko Mini</title></head>
<body>
  @foreach ($errors->all() as $pesan)<p><b>{{ $pesan }}</b></p>@endforeach

  @foreach ($barang as $b)
    <form method="post" action="/jual">
      @csrf
      <input type="hidden" name="kunci" value="{{ $kunci }}">
      <input type="hidden" name="barang" value="{{ $b->id }}">
      {{ $b->nama }}, stok {{ $b->stok }}
      <input type="number" name="jumlah" value="1" min="1">
      <button>Jual</button>
    </form>
  @endforeach

  <p>Debit {{ number_format($saldo->d, 0, ',', '.') }} = Kredit {{ number_format($saldo->k, 0, ',', '.') }}</p>
  <table>
    @foreach ($jurnal as $j)
      <tr><td>#{{ $j->transaksi_id }}</td><td>{{ $j->akun }}</td><td>{{ $j->debit }}</td><td>{{ $j->kredit }}</td></tr>
    @endforeach
  </table>
</body>
</html>
```

`{{ }}` otomatis membuat isi berbahaya tampil sebagai teks biasa. `@csrf` mencegah situs lain mengirim formulir atas nama Anda.

```powershell
php artisan migrate
```

```powershell
php artisan serve
```

Buka `http://localhost:8000`, jual beberapa kali, dan perhatikan debit selalu sama dengan kredit.

## 9. Tes untuk keadaan terburuk

Jangan hanya menguji yang lancar. Tulis tes untuk hal yang Anda takutkan.

**`tests/Feature/TokoTest.php`**

```php
<?php

namespace Tests\Feature;

use App\Ditolak;
use App\Penjualan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TokoTest extends TestCase
{
    use RefreshDatabase;

    public function test_tombol_ditekan_dua_kali_tercatat_sekali(): void
    {
        $kunci = (string) Str::uuid();
        $this->assertSame(Penjualan::simpan($kunci, 1, 2), Penjualan::simpan($kunci, 1, 2));
        $this->assertSame(8, (int) DB::table('barang')->value('stok'));
    }

    public function test_penjualan_yang_ditolak_tidak_meninggalkan_jejak(): void
    {
        try {
            Penjualan::simpan((string) Str::uuid(), 1, 99);
            $this->fail('Seharusnya ditolak');
        } catch (Ditolak $e) {
            $this->assertSame('Stok tidak cukup. Tersisa 10.', $e->getMessage());
        }
        $this->assertSame(0, DB::table('transaksi')->count());
        $this->assertSame(10, (int) DB::table('barang')->value('stok'));
    }

    public function test_dari_halaman_sampai_jurnal(): void
    {
        $this->post('/jual', ['kunci' => (string) Str::uuid(), 'barang' => 1, 'jumlah' => 10])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Debit 1.300.000 = Kredit 1.300.000');
        $this->assertSame(0, (int) DB::table('barang')->value('modal'));
    }
}
```

Hapus tes contoh bawaan Laravel, karena halaman depannya sudah kita ganti:

```powershell
Remove-Item tests/Feature/ExampleTest.php
```

```powershell
php artisan test
```

Selesai. Anda baru saja membuat kasir dengan pembukuan berpasangan.

---

# Bagian B: bedah aplikasi yang asli

## Peta berkas

| Mini | Asli | Isinya |
|---|---|---|
| `fn jual` | [engine/src/commands.rs](engine/src/commands.rs) | Semua transaksi: jual, beli, impor, sewa, gaji, retur, batal |
| `fn seimbang` | [engine/src/book.rs](engine/src/book.rs) | Pemeriksaan terakhir sebelum jurnal boleh disimpan |
| nama akun | [engine/src/chart.rs](engine/src/chart.rs) | Bagan akun dan daftar jenis biaya |
| – | [engine/src/money.rs](engine/src/money.rs) | Pembulatan, kurs, jumlah pecahan (1,5 kg) |
| – | [engine/src/report.rs](engine/src/report.rs) | Laba rugi, neraca, arus kas |
| – | [engine/src/project.rs](engine/src/project.rs) | Proyeksi dan uji terburuk |
| – | [engine/src/verify.rs](engine/src/verify.rs) | Menghitung ulang seluruh buku |
| `Mesin.php` | [app/Services/Engine.php](app/Services/Engine.php) | Jembatan ke Rust |
| `Penjualan.php` | [app/Services/Ledger.php](app/Services/Ledger.php) | Satu-satunya pintu untuk menyimpan transaksi |
| – | [app/Services/Guardian.php](app/Services/Guardian.php) | Cadangan, pemulihan, pemeriksaan |
| `/jual` | [app/Http/Controllers/PosController.php](app/Http/Controllers/PosController.php) | Kasir |
| – | [app/Forms](app/Forms) | Semua isian selain kasir |
| – | [app/Services/Rosters.php](app/Services/Rosters.php) | Aturan jadwal, cuti, dan absen (tanpa Rust, karena tidak menyentuh buku) |
| `TokoTest` | [tests/Feature/SkenarioTerburukTest.php](tests/Feature/SkenarioTerburukTest.php) | Tes keadaan terburuk |
| – | [tests/Feature/DataAsliTest.php](tests/Feature/DataAsliTest.php) | Hari pertama dari database kosong |

Ikuti satu penjualan dari awal sampai akhir: [kasir.js](public/js/kasir.js) → `PosController::store` → `Ledger::post` → `main.rs` (`post`) → `commands.rs` (`Sale`) → `book.rs` (`check`) → `Ledger::store`.

## Pelajaran 1: catatan tidak pernah diubah

Tidak ada tombol "edit" atau "hapus" transaksi. Salah catat diperbaiki dengan **jurnal balik**: transaksi baru dengan debit dan kredit ditukar. Riwayatnya utuh dan orang tidak bisa diam-diam menghapus penjualan.

Database juga ikut menjaga. Lihat *trigger* di [migrasi](database/migrations/2026_12_23_000001_create_ccm_tables.php): perintah `UPDATE` dan `DELETE` pada jurnal ditolak, walau dari kode Laravel sendiri.

## Pelajaran 2: rantai sidik jari

Bagaimana kalau seseorang membuka berkas databasenya langsung dan mematikan trigger-nya? Tiap transaksi menyimpan sidik jari SHA-256 dari isinya **ditambah sidik jari transaksi sebelumnya**. Mengubah satu angka lama membuat semua sesudahnya tidak cocok. Lihat `hash` di `book.rs` dan pemeriksaannya di `verify.rs`.

Batasnya: orang yang punya akses penuh dan menghitung ulang seluruh rantai tetap bisa lolos. Karena itu, simpan salinan cadangan di tempat lain.

## Pelajaran 3: dua kasir, satu barang terakhir

Ada tiga lapis:

1. Database dikunci sejak awal transaksi (`IMMEDIATE` di [config/database.php](config/database.php), `lockForUpdate` di `Ledger.php`).
2. Kalau bentrok, Laravel mengulang sampai 3 kali.
3. Nomor transaksi unik dan berurutan. Dua proses yang menghitung dari keadaan lama akan memakai nomor yang sama, dan yang kedua ditolak database.

Tesnya menjalankan empat proses sungguhan pada detik yang sama. Coba hapus `DB::transaction` di `Ledger.php`, jalankan tes di bawah, dan lihat tesnya gagal. Lalu kembalikan.

```powershell
php artisan test --filter=berebut
```

**Kebiasaan bagus: tes yang belum pernah Anda lihat gagal belum tentu menguji apa pun.**

## Pelajaran 4: internet putus

Kasir menyimpan penjualan di perangkat, lalu mengirimnya saat tersambung. Kunci UUID dibuat **di perangkat** dan ikut dikirim. Kalau jawaban server hilang di jalan lalu dikirim ulang, server mengenali kuncinya. Lihat [kasir.js](public/js/kasir.js) dan [sw.js](public/sw.js).

## Pelajaran 5: jangan percaya browser

Siapa pun bisa mengubah harga lewat alat pengembang di browser. Karena itu harga dari browser hanya **dibandingkan** dengan harga resmi. Kalau berbeda, transaksi ditolak dan kasir diminta memuat ulang. Hak akses juga diperiksa di server ([Role.php](app/Http/Middleware/Role.php)), bukan sekadar menyembunyikan tombol.

---

# Latihan di aplikasi asli

## Latihan 1: tambah jenis biaya "keamanan" (mudah)

Hanya satu berkas, [engine/src/chart.rs](engine/src/chart.rs).

1. Di `ACCOUNTS`, setelah baris `6-8000`, tambahkan:

   ```rust
   ("6-8100", "Beban Keamanan", Beban),
   ```

2. Di `TEMPLATES`, setelah baris `rawat`, tambahkan:

   ```rust
   ("aman", "Bayar iuran keamanan", "6-8100", "$"),
   ```

3. Bangun ulang. Matikan dulu servernya kalau Windows bilang berkasnya sedang dipakai:

   ```powershell
   cargo build --release --manifest-path engine/Cargo.toml
   ```

4. Buka **Operasional > Kas & biaya**, lalu catat transaksi. Jenis barunya sudah ada di pilihan, laba rugi, neraca saldo, dan proyeksi, karena Laravel membaca bagan akun dari Rust.

## Latihan 2: tambah aturan (sedang)

Tolak penjualan di atas 500 buah per baris, karena biasanya salah ketik. Tulis tesnya lebih dulu di [engine/tests/rules.rs](engine/tests/rules.rs), lihat tesnya gagal, lalu tambahkan aturannya pada `Sale` di `commands.rs`. Ingat, jumlah disimpan dalam seperseribu: 500 buah = `500 * QTY`.

## Latihan 3: tambah kejadian terburuk (sedang)

Di `project.rs`, tambahkan kejadian "Karyawan kunci keluar": penjualan turun 30% selama 2 bulan. Tambahkan juga sarannya di [terburuk.blade.php](resources/views/terburuk.blade.php), pada daftar `$what`.

## Latihan 4: pajak (sulit)

Aplikasi ini belum menghitung PPN atau PPh. Rancang dulu di kertas: akun apa yang bertambah (Utang PPN), siapa yang mencatat, dan kapan disetor. Tanyakan ke konsultan pajak sebelum menulis kodenya.

---

# Kalau macet

| Gejala | Penyebab | Obatnya |
|---|---|---|
| "Mesin akuntansi tidak menjawab" | Rust belum dibangun | `cargo build --release --manifest-path engine/Cargo.toml` |
| `cargo` tidak dikenali | Terminal dibuka sebelum Rust dipasang | Buka terminal baru |
| "Access is denied" saat membangun | Mesin sedang dipakai | Hentikan server, lalu bangun ulang |
| Perubahan `.env` tidak terasa | Konfigurasi tersimpan | `php artisan config:clear` |
| Halaman error 500 | Banyak kemungkinan | Baca baris terakhir di `storage/logs` |
| Tampilan lama terus muncul | Tersimpan di browser | Ctrl+F5 |

# Urutan belajar yang saya sarankan

1. Kerjakan Bagian A sambil **mengetik sendiri**, jangan menyalin.
2. Baca `commands.rs`, bagian `Sale` dan `Purchase` saja.
3. Latihan 1, lalu 2.
4. Baca tes di `SkenarioTerburukTest.php`. Nama tesnya bisa dibaca seperti daftar aturan usaha.
5. Bacaan resmi: [The Rust Book](https://doc.rust-lang.org/book/) bab 1 sampai 9, dan [dokumentasi Laravel](https://laravel.com/docs/12.x) bagian Routing, Blade, Eloquent, dan Database Transactions.
