<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Entry;
use App\Models\User;
use Tests\TestCase;

class AksesTest extends TestCase
{
    public function test_tanpa_masuk_tidak_ada_yang_terbuka(): void
    {
        $this->get('/laporan')->assertRedirect('/masuk');
        $this->getJson('/kasir/token')->assertUnauthorized();
        $this->postJson('/isian/kas')->assertUnauthorized();
    }

    public function test_kasir_hanya_bisa_menjual(): void
    {
        $this->as('kasir');
        $this->get('/')->assertRedirect('/kasir');
        $this->get('/kasir')->assertOk();
        $this->get('/stok')->assertOk()->assertDontSee('Harga modal')->assertDontSee('Nilai stok');
        foreach (['/laporan', '/proyeksi', '/beli', '/pengaturan', '/transaksi/1', '/barang/1', '/operasional/gaji', '/isian/kas', '/isian/batal?id=1', '/isian/retur?id=1'] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->form('kas', ['template' => 'prive', 'amount' => '1000', 'method' => 'tunai', 'biz' => 'umum'])->assertForbidden();
        $this->get('/struk/'.Entry::firstWhere('kind', 'jual')->id)->assertNotFound(); // struk orang lain
    }

    public function test_admin_tidak_bisa_menutupi_jejak(): void
    {
        $this->as('admin')->get('/laporan')->assertOk();
        foreach (['batal?id=5', 'tutupbuku', 'pengguna', 'hapus?ref=x'] as $f) {
            $this->get("/isian/$f")->assertForbidden();
        }
        $this->post('/pengaturan/cadangkan')->assertForbidden();
        $this->get('/pengaturan/cadangan/ccm-x.sqlite')->assertForbidden();
    }

    public function test_pengguna_dinonaktifkan_langsung_keluar(): void
    {
        $kasir = User::firstWhere('role', 'kasir');
        $this->as('pemilik')->form("pengguna?id=$kasir->id", ['name' => $kasir->name, 'email' => $kasir->email, 'role' => 'kasir', 'active' => '0'])->assertOk();
        $this->actingAs($kasir->fresh())->get('/kasir')->assertRedirect('/masuk');
        $this->assertGuest();
    }

    public function test_pemilik_tidak_bisa_mengunci_diri_sendiri(): void
    {
        $me = User::firstWhere('role', 'pemilik');
        $this->as('pemilik')->form("pengguna?id=$me->id", ['name' => $me->name, 'email' => $me->email, 'role' => 'kasir', 'active' => '1'])->assertStatus(422);
    }

    public function test_tebak_kata_sandi_dibatasi_dan_tercatat(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['email' => 'pemilik@demo.test', 'password' => "salah$i"])->assertRedirect();
        }
        $this->post('/masuk', ['email' => 'pemilik@demo.test', 'password' => 'untuk-tes-saja'])->assertStatus(429);
        $this->assertSame(5, AuditLog::where('action', 'Gagal masuk')->count());
    }

    public function test_akun_contoh_mati_di_data_asli(): void
    {
        config(['ccm.demo' => false]);
        $this->post('/masuk', ['email' => 'pemilik@demo.test', 'password' => 'untuk-tes-saja']);
        $this->assertGuest();
        $this->post('/masuk/demo/pemilik')->assertNotFound();
        $this->get('/masuk')->assertDontSee('/masuk/demo/');
        $this->artisan('ccm:demo', ['--force' => true])->assertFailed();
        $this->assertGreaterThan(700, Entry::count());
    }

    public function test_isian_berbahaya_ditampilkan_sebagai_teks(): void
    {
        $this->as('admin')->form('kontak?jenis=pemasok', ['name' => '<script>alert(1)</script>', 'detail' => 'Lokal'])->assertOk();
        $this->get('/isian/beli')->assertOk()->assertDontSee('<script>alert(1)', false);
        $this->get('/beli')->assertHeader('X-Frame-Options', 'DENY');
    }
}
