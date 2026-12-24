<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Services\Ledger;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HalamanTest extends TestCase
{
    public static function pages(): array
    {
        return array_map(fn ($u) => [$u], ['/', '/kasir', '/stok', '/stok/bahan', '/stok/menu', '/beli', '/operasional', '/operasional/gaji', '/operasional/kas', '/jadwal', '/jadwal?minggu=2020-01-01', '/jadwal?minggu=ngawur', '/jadwal/rekap', '/jadwal/rekap?bulan=2026-13', '/laporan', '/laporan?periode=semua', '/laporan/neraca',
            '/laporan/neraca?periode=2020-13', '/laporan/jurnal?periode=semua', '/laporan/buku-besar?akun=1-1200&periode=semua', '/laporan/buku-besar?akun=ngawur', '/laporan/neraca-saldo', '/laporan/arus-kas?periode=semua', '/proyeksi', '/proyeksi/terburuk?bulan=12',
            '/pengaturan', '/pemberitahuan', '/cari', '/cari?q=creative', '/cari?q=PJ-00100', '/cari?q=%25_']);
    }

    #[DataProvider('pages')]
    public function test_semua_halaman_terbuka(string $url): void
    {
        $this->as('pemilik')->get($url)->assertOk();
    }

    public function test_semua_isian_terbuka(): void
    {
        $this->as('pemilik');
        $one = fn ($kind) => Contact::firstWhere('kind', $kind)->id;
        $urls = ['barang', 'barang?jenis=bahan', 'barang?jenis=menu', 'opname', 'rusak', 'beli', 'kontak?jenis=penyewa', 'kontak?jenis=karyawan', 'kontak?id='.$one('pemasok'), 'tagih?id='.$one('penyewa'), 'deposit?id='.$one('penyewa'), 'gaji?id='.$one('karyawan').'&bulan=2026-01', 'kas', 'jurnal', 'pengguna', 'pengguna?id=2', 'tutupbuku', 'susun', 'susun?id='.$one('karyawan'), 'cuti', 'absen', 'toko', 'toko?id=1', 'hari?id='.$one('karyawan').'&tanggal='.today()->toDateString(), 'bukashift',
            'retur?id='.Entry::firstWhere('kind', 'jual')->id, 'kembalikan?id='.Entry::firstWhere('kind', 'beli')->id, 'batal?id=5', 'sembunyikan?id=1'];
        foreach (Item::all() as $i) {
            $urls[] = "barang?id=$i->id";
        }
        foreach (app(Ledger::class)->outstanding() as $o) {
            $urls[] = ['1-1300' => 'hapus', '2-1100' => 'bayar', '2-1200' => 'pakaideposit', '1-1500' => 'terima'][$o['account']].(($o['account'] === '1-1500') ? '?id='.$o['entry_id'] : '?ref='.urlencode($o['ref']));
        }
        foreach ($urls as $u) {
            $this->get("/isian/$u")->assertOk()->assertSee('dlg-title');
        }
        foreach (Entry::whereIn('id', range(1, 60))->orWhere('meta', 'like', '%transit%')->pluck('id') as $id) {
            $this->get("/transaksi/$id")->assertOk();
        }
        foreach (Item::pluck('id') as $id) {
            $this->get("/barang/$id")->assertOk();
        }
    }

    public function test_proyeksi_dihitung_mesin_rust(): void
    {
        $r = $this->as('pemilik')->getJson('/proyeksi/hitung?volume=-50&growth=0&cost=0&fixed=0&bulan=6&skenario=sendiri')->assertOk();
        $this->assertCount(6, $r['chart']['chosen']);
        $this->assertArrayHasKey('pesimis', $r['presets']);
        $this->getJson('/proyeksi/hitung?volume=999&growth=0&cost=0&fixed=0&bulan=6&skenario=x')->assertStatus(422);
    }

    public function test_struk(): void
    {
        $this->as('pemilik')->get('/struk/'.Entry::firstWhere('kind', 'jual')->id)->assertOk()->assertSee('Total');
        $this->get('/struk/'.Entry::firstWhere('kind', 'beli')->id)->assertNotFound();
    }
}
