# Keadaan terburuk dan pengamannya

"Dites" berarti ada tes otomatis yang memaksa kejadian itu terjadi. Lihat [tests/Feature](tests/Feature) dan [engine/tests](engine/tests).

## 1. Teknis

| Kejadian | Yang dilakukan aplikasi | Yang Anda lakukan | Dites |
|---|---|---|---|
| Internet putus saat menjual | Penjualan disimpan di perangkat, dikirim otomatis saat tersambung | Jangan hapus data browser. Shift tidak bisa ditutup sebelum semua terkirim | Ya, di browser |
| Tombol ditekan dua kali, atau terkirim ulang | Tercatat sekali | Tidak ada | Ya |
| Listrik mati saat menyimpan | Semua tersimpan atau tidak sama sekali | Cek transaksi terakhir | Ya, dengan kegagalan di tengah proses |
| Mesin Rust rusak | Transaksi ditolak, tidak ada yang disimpan setengah | Bangun ulang mesinnya | Ya |
| Dua kasir menjual barang terakhir | Satu berhasil, yang lain diberi tahu stok habis | Tidak ada | Ya, 4 proses sekaligus |
| Komputer rusak atau hilang | Ada cadangan tiap tutup shift dan tiap malam | Isi `CCM_BACKUP_COPY` **sekarang**. Tanpa itu, cadangan ikut hilang | Ya, sampai pulih |
| Toko kosong karena yang jaga cuti | Ada pemberitahuan sehari sebelumnya | Pindahkan orang dari toko lain di menu Jadwal | Ya |
| Karyawan berhenti, jadwalnya masih ada | Jadwal sesudah hari ini dihapus saat ia dinonaktifkan | Susun penggantinya | Ya |
| Berkas cadangan rusak | Ditolak sebelum data sekarang disentuh | Pilih cadangan lain | Ya |

## 2. Kecurangan dan salah catat

| Kejadian | Yang dilakukan aplikasi | Dites |
|---|---|---|
| Penjualan dihapus supaya uangnya bisa diambil | Tidak ada tombol hapus, dan database menolak perubahan | Ya |
| Berkas database diubah langsung | Ketahuan saat pemeriksaan, termasuk bila transaksi terakhir dibuang | Ya |
| Uang laci kurang | Kasir menghitung tanpa diberi tahu angka seharusnya. Selisihnya dicatat atas nama kasir | Ya |
| Harga atau potongan diakali dari browser | Harga dicocokkan dengan database. Batas potongan: kasir 5%, admin 25%, pemilik 90% | Ya |
| Laporan bulan lalu diam-diam berubah | Tutup buku mengunci semua tanggal sebelumnya | Ya |
| Gaji dibayar dua kali | Satu gaji per orang per bulan | Ya |
| Salah catat | Dibatalkan dengan jurnal balik beserta alasannya | Ya |
| Kata sandi ditebak | Dibatasi 5 kali per menit dan tercatat di riwayat | Ya |
| Karyawan keluar masih bisa masuk | Akun dinonaktifkan dan langsung keluar | Ya |
| Absen atau cuti diubah diam-diam | Tiap perubahan tercatat di riwayat dengan nama pengubahnya | Ya |
| Jam pulang lupa diisi | Ada pemberitahuan esok harinya | Ya |
| Cuti melebihi jatah | Ditolak, tidak ada harinya yang tersimpan | Ya |

**Yang tidak bisa dicegah aplikasi:** kasir menjual tanpa mencatat. Obatnya di luar aplikasi: stok opname rutin, kamera di kasir, dan kebiasaan memberi struk. Selisih opname yang berulang pada satu barang adalah tanda pertama.

## 3. Usaha

Angkanya dihitung dari data Anda di **Proyeksi > Uji terburuk**. Contoh di bawah memakai data contoh, 6 bulan ke depan.

| Kejadian | Anggapannya | Dampak ke laba | Persiapan |
|---|---|---|---|
| Penjualan anjlok | Turun 50% selama 3 bulan | −43,2 jt | Kurangi belanja stok minggu itu juga |
| Semua penyewa keluar | Sewa nol, deposit dikembalikan | −36,0 jt | Kontrak dengan pemberitahuan 2 bulan. Jangan pakai uang deposit |
| Harga bahan melonjak | Naik 30%, harga jual tetap | −22,3 jt | Hitung ulang modal per porsi, cari pemasok kedua |
| Rupiah melemah | Harga modal mainan naik 25% | −15,0 jt | Hitung harga jual dari harga beli **berikutnya** |
| Kiriman impor hilang | Barang di jalan hilang, penjualan mainan turun 60% selama 2 bulan | −17,7 jt | Asuransi, pecah pesanan besar |
| Kulkas rusak | Semua bahan terbuang, makanan dan minuman tutup 1 bulan | −26,1 jt | Stok bahan cukup 3 sampai 4 hari |
| Toko tutup total | Tidak ada penjualan 2 bulan, gaji tetap jalan | −57,5 jt | Dana darurat 3 bulan biaya tetap |
| **Semua bersamaan** | Gabungan yang terberat | −152,4 jt | Kasnya harus tetap di atas nol |

Kejadian ini juga bisa langsung dicatat saat benar-benar terjadi: kiriman datang kurang atau hilang, retur pelanggan, retur ke pemasok, bahan basi, penyewa menunggak lalu pergi (deposit dipakai, sisanya dihapus), dan selisih kas.

## Kebiasaan yang paling melindungi

1. **Harian:** buka dan tutup shift dengan menghitung uang.
2. **Mingguan:** stok opname untuk 5 barang termahal. Lihat lonceng pemberitahuan.
3. **Bulanan:** cocokkan saldo bank dengan mutasi asli, periksa laporan, lalu tutup buku.
4. **Tiga bulan sekali:** coba pulihkan satu cadangan di komputer lain. Cadangan yang belum pernah dicoba belum tentu bisa dipakai.
