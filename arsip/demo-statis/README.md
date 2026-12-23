# CCM ERP

Mini ERP untuk Edu Creative (mainan edukasi), Nasimura (makanan), Boothcin (minuman), dan sewa tempat:
kasir, stok, pembelian, gaji, sewa, akuntansi debit/kredit, dan proyeksi laba rugi.

## Menjalankan demo

Klik dua kali `index.html`, atau jalankan server lokal:

    python -m http.server 5178

Data demo tersimpan di browser dan bisa dikembalikan lewat menu Pengaturan.

## Menyambungkan ke Supabase

1. Buat proyek Supabase baru, lalu jalankan `supabase/schema.sql` di SQL Editor.
2. Buat pengguna di Authentication > Users dan matikan pendaftaran umum.
3. Daftarkan pengguna itu sebagai anggota (perintah di baris terakhir `schema.sql`).
4. Isi `config.js` dengan Project URL dan Publishable key. Jangan pernah memakai secret key.

Database mulai kosong. Urutan mengisinya: setor modal, pemasok/penyewa/karyawan, barang beserta stok awal, lalu transaksi.

## Struktur

| Berkas | Isi |
| --- | --- |
| `js/ledger.js` | Mesin akuntansi: jurnal, stok rata-rata bergerak, laporan, proyeksi |
| `js/seed.js` | Data demo |
| `js/store.js` | Penyimpanan: browser (demo) atau Supabase |
| `js/app.js` | Halaman dan formulir |
| `js/glass.js` | Efek pembiasan Liquid Glass (Chromium) |
| `js/motion.js` | Animasi GSAP dan ScrollTrigger (pustakanya di `js/vendor`) |
| `supabase/schema.sql` | Tabel, aturan keamanan, dan fungsi `post_entry` |

Tes mesin akuntansi: `node --test`
