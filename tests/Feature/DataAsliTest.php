<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Hari pertama memakai data asli: database kosong, tidak ada akun contoh. */
class DataAsliTest extends TestCase
{
    public function test_hari_pertama_dari_kosong_sampai_menjual(): void
    {
        config(['ccm.demo' => false]);
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->artisan('ccm:demo', ['--force' => true])->assertFailed();
        $password = Str::random(16);
        $this->artisan('ccm:pemilik')->expectsQuestion('Nama', 'Pemilik Asli')->expectsQuestion('Email', 'pemilik@contoh.test')
            ->expectsQuestion('Kata sandi (minimal 10 huruf)', $password)->assertSuccessful();

        $this->get('/masuk')->assertOk()->assertDontSee('/masuk/demo', false);
        $this->post('/masuk', ['email' => 'pemilik@contoh.test', 'password' => $password])->assertRedirect('/');
        $this->assertSame('Pemilik Asli', Auth::user()->name);

        // Semua halaman dan isian harus tetap terbuka walau belum ada data sama sekali.
        foreach (HalamanTest::pages() as [$url]) {
            $this->get($url)->assertOk();
        }
        foreach (['barang', 'barang?jenis=bahan', 'barang?jenis=menu', 'opname', 'rusak', 'beli', 'kontak?jenis=pemasok', 'kas', 'jurnal', 'pengguna', 'tutupbuku', 'bukashift'] as $form) {
            $this->get("/isian/$form")->assertOk();
        }
        $this->getJson('/proyeksi/hitung?volume=0&growth=0&cost=0&fixed=0&bulan=6&skenario=dasar')->assertOk();

        // Setor modal, daftar pemasok dan barang, belanja, lalu jual.
        $this->form('kas', ['template' => 'modal', 'amount' => '5.000.000', 'biz' => 'umum', 'method' => 'bank'])->assertOk();
        $this->form('kontak?jenis=pemasok', ['name' => 'Pemasok Pertama', 'detail' => 'Jakarta'])->assertOk();
        $this->form('barang', ['name' => 'Puzzle Pertama', 'sku' => 'P-1', 'uom' => 'pcs', 'price' => '80.000'])->assertOk();
        $toy = Item::sole();
        $this->form('beli', ['contact_id' => Contact::sole()->id, 'items' => [['item_id' => $toy->id, 'qty' => '10', 'price' => '50000']], 'currency' => 'IDR', 'extra' => '0', 'method' => 'bank', 'transit' => '0'])->assertOk();
        $this->sale($toy, 3)->assertOk();

        $this->assertSame(7000, $toy->fresh()->qty);
        $this->assertSame(3, Entry::count());
        $this->assertSame(1, User::count());
        foreach (HalamanTest::pages() as [$url]) {
            $this->get($url)->assertOk();
        }
        $this->assertBooksOk();
    }
}
