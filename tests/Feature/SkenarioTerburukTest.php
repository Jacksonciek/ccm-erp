<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\Guardian;
use App\Services\Ledger;
use App\Support\Fmt;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SkenarioTerburukTest extends TestCase
{
    /* ───────── internet, listrik, dan mesin ───────── */

    public function test_penjualan_terkirim_dua_kali_tercatat_sekali(): void
    {
        $toy = $this->toy();
        $key = (string) Str::uuid();
        $a = $this->as('admin')->sale($toy, 2, ['key' => $key])->assertOk();
        $b = $this->sale($toy, 2, ['key' => $key])->assertOk();
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame($toy->qty - 2000, $toy->fresh()->qty);
        $this->assertBooksOk();
    }

    public function test_mesin_rust_mati_tidak_ada_yang_tersimpan(): void
    {
        $toy = $this->toy();
        $before = Entry::count();
        config(['ccm.engine' => base_path('tidak-ada.exe')]);
        $this->as('admin')->sale($toy)->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'tidak ada yang disimpan'));
        $this->assertSame($before, Entry::count());
        $this->assertSame($toy->qty, $toy->fresh()->qty);
    }

    public function test_gagal_di_tengah_jalan_membatalkan_semuanya(): void
    {
        $toy = $this->toy();
        $before = [Entry::count(), DB::table('lines')->count(), $toy->qty];
        // Seperti disk penuh tepat setelah jurnal ditulis tetapi sebelum mutasi stok masuk.
        DB::unprepared("CREATE TRIGGER rusak BEFORE INSERT ON moves BEGIN SELECT RAISE(ABORT, 'disk penuh'); END");
        $this->as('admin')->sale($toy)->assertStatus(500);
        $this->assertSame($before, [Entry::count(), DB::table('lines')->count(), $toy->fresh()->qty]);
    }

    /** Dua proses sungguhan memperebutkan barang yang sama lewat database yang sama. */
    public function test_dua_kasir_berebut_barang_terakhir(): void
    {
        $toy = $this->toy();
        $left = intdiv($toy->qty, 1000);
        $code = '$i=App\Models\Item::find('.$toy->id.'); try { app(App\Services\Ledger::class)->post(App\Models\User::find(1), (string) Str::uuid(), today()->toDateString(), ["type"=>"sale","cart"=>[["item_id"=>$i->id,"qty"=>'.($left * 1000).',"price"=>$i->price]],"method"=>"tunai","discount"=>0]); echo "TERJUAL"; } catch (App\Support\RuleViolation $e) { echo "DITOLAK"; }';
        $script = storage_path('framework/testing/rebutan.php');
        file_put_contents($script, '<?php require '.var_export(base_path('vendor/autoload.php'), true).'; $app = require '.var_export(base_path('bootstrap/app.php'), true).'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); use Illuminate\Support\Str; config(["database.connections.sqlite.database" => '.var_export(DB::getDatabaseName(), true).']); DB::purge(); time_sleep_until('.(microtime(true) + 3).'); '.str_replace('use Illuminate\Support\Str;', '', $code));
        // Semua proses siap dulu, lalu menjual pada detik yang sama.
        $all = array_map(fn () => tap(new Process([PHP_BINARY, $script], env: ['DB_CONNECTION' => 'sqlite', 'CACHE_STORE' => 'array']))->start(), range(1, 4));
        $out = array_map(function ($p) {
            $p->wait();

            return $p->getOutput().$p->getErrorOutput();
        }, $all);
        sort($out);
        $this->assertSame(['DITOLAK', 'DITOLAK', 'DITOLAK', 'TERJUAL'], $out);
        $this->assertSame(0, $toy->fresh()->qty);
        $this->assertBooksOk();
    }

    public function test_komputer_rusak_data_kembali_dari_cadangan(): void
    {
        $guardian = app(Guardian::class);
        $this->as('admin')->sale($this->toy())->assertOk();
        $kept = $this->last()->id;
        $file = $guardian->backup();
        $this->sale($this->toy())->assertOk();
        $this->assertSame($kept, $guardian->restore($file));
        $this->assertSame($kept, $this->last()->id);
        $this->assertBooksOk();
        $this->assertCount(2, $guardian->backups()); // keadaan sebelum pemulihan juga tersimpan
    }

    public function test_cadangan_rusak_ditolak_sebelum_data_disentuh(): void
    {
        $bad = config('ccm.backup_dir');
        @mkdir($bad, recursive: true);
        file_put_contents($bad .= '/ccm-rusak.sqlite', 'bukan database');
        $before = Entry::count();
        try {
            app(Guardian::class)->restore($bad);
            $this->fail('Seharusnya ditolak');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('rusak', $e->getMessage());
        }
        $this->assertSame($before, Entry::count());
    }

    /* ───────── kecurangan ───────── */

    public function test_catatan_tidak_bisa_diubah_atau_dihapus(): void
    {
        foreach (['entries' => 'memo', 'lines' => 'd', 'moves' => 'qty', 'audit_logs' => 'detail'] as $table => $column) {
            DB::table('audit_logs')->insert(['action' => 'x', 'detail' => 'x', 'created_at' => now()]);
            foreach ([fn () => DB::table($table)->limit(1)->update([$column => 1]), fn () => DB::table($table)->delete()] as $try) {
                try {
                    $try();
                    $this->fail("$table bisa diubah");
                } catch (QueryException $e) {
                    $this->assertStringContainsString('jurnal balik', $e->getMessage());
                }
            }
        }
    }

    public function test_perubahan_langsung_di_berkas_database_ketahuan(): void
    {
        $this->assertBooksOk();
        DB::unprepared('DROP TRIGGER lines_no_update');
        // Diubah berpasangan supaya neraca tetap seimbang; hanya sidik jari yang bisa menangkapnya.
        DB::update('UPDATE lines SET d = d * 2, c = c * 2 WHERE entry_id = 100');
        $r = app(Guardian::class)->verify();
        $this->assertFalse($r['ok']);
        $this->as('pemilik')->get('/pemberitahuan')->assertSee('Pemeriksaan pembukuan menemukan masalah');
    }

    public function test_transaksi_terakhir_yang_dibuang_ketahuan(): void
    {
        $this->as('admin')->form('kas', ['template' => 'modal', 'amount' => '1000', 'method' => 'tunai', 'biz' => 'umum'])->assertOk();
        $this->assertBooksOk();
        foreach (['entries', 'lines', 'moves'] as $t) {
            DB::unprepared("DROP TRIGGER {$t}_no_delete");
        }
        $id = $this->last()->id;
        DB::delete('DELETE FROM lines WHERE entry_id = ?', [$id]);
        DB::delete('DELETE FROM moves WHERE entry_id = ?', [$id]);
        DB::delete('DELETE FROM entries WHERE id = ?', [$id]);
        $this->assertFalse(app(Guardian::class)->verify()['ok']);
    }

    public function test_harga_dan_potongan_tidak_bisa_diakali_dari_browser(): void
    {
        $toy = $this->toy();
        $this->as('kasir')->form('bukashift', ['opening' => '100.000'])->assertOk();
        $cart = [['item_id' => $toy->id, 'qty' => 1, 'price' => 1]];
        $this->sale($toy, 1, ['cart' => $cart])->assertStatus(422);
        $this->sale($toy, 1, ['discount' => intdiv($toy->price, 2)])->assertStatus(422);
        $this->sale($toy, 1, ['discount' => intdiv($toy->price * 4, 100)])->assertOk();
        $this->sale($toy, 1, ['date' => today()->subDays(10)->toDateString()])->assertStatus(422);
        $this->sale($toy, 1, ['date' => today()->addDay()->toDateString()])->assertStatus(422);
        $this->sale($toy, 1, ['user' => 1])->assertStatus(422);
    }

    public function test_uang_laci_kurang_tercatat_atas_nama_kasir(): void
    {
        $toy = $this->toy();
        $this->as('kasir')->sale($toy)->assertStatus(422)->assertJsonPath('message', 'Buka shift dulu sebelum berjualan.');
        $this->form('bukashift', ['opening' => '200.000'])->assertOk();
        $this->form('bukashift', ['opening' => '0'])->assertStatus(422);
        $this->sale($toy)->assertOk();
        $this->sale($toy, 1, ['method' => 'bank'])->assertOk(); // QRIS tidak menambah uang laci
        $this->get('/isian/tutupshift')->assertOk()->assertDontSee(Fmt::id(200000 + $toy->price));
        $this->form('tutupshift', ['counted' => (string) (200000 + $toy->price - 15000)])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'kurang Rp 15.000'));
        $shift = Shift::firstOrFail();
        $this->assertSame(-15000, $shift->counted - $shift->expected);
        $this->assertSame('shift', $this->last()->kind);
        $this->assertSame(-15000, $this->last()->cash);
        $this->assertCount(1, app(Guardian::class)->backups());
        $this->get('/isian/tutupshift')->assertNotFound();
        $this->assertBooksOk();
    }

    public function test_bulan_yang_dikunci_tidak_bisa_disusupi(): void
    {
        $lock = today()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $this->as('pemilik')->form('tutupbuku', ['date' => today()->toDateString()])->assertStatus(422);
        $this->form('tutupbuku', ['date' => $lock])->assertOk();
        $this->assertSame($lock, Setting::read('lock_date'));
        $this->form('kas', ['date' => $lock, 'template' => 'modal', 'amount' => '5000', 'method' => 'tunai', 'biz' => 'umum'])->assertStatus(422);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Tutup buku']);
    }

    /* ───────── kejadian di toko ───────── */

    public function test_impor_datang_kurang_dan_sisanya_hilang(): void
    {
        $this->as('pemilik');
        $toy = $this->toy();
        $this->form('beli', ['contact_id' => Contact::firstWhere('detail', 'Impor')->id, 'items' => [['item_id' => $toy->id, 'qty' => '10', 'price' => '12,5']], 'currency' => 'CNY', 'rate' => '2280', 'extra' => '50.000', 'method' => 'utang', 'transit' => '1'])->assertOk();
        $buy = $this->last();
        $this->assertSame($toy->qty, $toy->fresh()->qty); // belum datang, belum masuk stok
        $this->form("terima?id=$buy->id", ['items' => [$toy->id => '11'], 'rest' => 'menyusul', 'extra' => '', 'method' => 'bank'])->assertStatus(422);
        $this->form("terima?id=$buy->id", ['items' => [$toy->id => '6'], 'rest' => 'menyusul', 'extra' => '', 'method' => 'bank'])->assertOk();
        $this->form("batal?id=$buy->id", ['memo' => 'coba'])->assertStatus(422); // sudah ada penerimaan
        $this->form("terima?id=$buy->id", ['items' => [$toy->id => '3'], 'rest' => 'hilang', 'extra' => '25.000', 'method' => 'bank'])->assertOk();
        $this->assertSame($toy->qty + 9000, $toy->fresh()->qty);
        $this->assertArrayNotHasKey("$buy->key-kirim", app(Ledger::class)->outstanding('1-1500'));
        $this->assertBooksOk();
    }

    public function test_retur_pelanggan_dan_bahan_basi(): void
    {
        $this->as('admin');
        $toy = $this->toy();
        $this->sale($toy, 3)->assertOk();
        $sale = $this->last();
        $this->form("retur?id=$sale->id", ['items' => [$toy->id => '2'], 'method' => 'tunai', 'damaged' => '1', 'memo' => 'roda lepas'])->assertOk();
        $this->form("retur?id=$sale->id", ['items' => [$toy->id => '2'], 'method' => 'tunai', 'damaged' => '0', 'memo' => 'lagi'])->assertStatus(422); // tinggal 1
        $this->assertSame($toy->qty - 3000, $toy->fresh()->qty);
        $egg = Item::where('kind', 'bahan')->where('qty', '>', 1500)->first();
        $this->form('rusak', ['item_id' => $egg->id, 'qty' => '1,5', 'memo' => ''])->assertStatus(422);
        $this->form('rusak', ['item_id' => $egg->id, 'qty' => '1,5', 'memo' => 'listrik padam'])->assertOk();
        $this->assertSame($egg->qty - 1500, $egg->fresh()->qty);
        $this->assertBooksOk();
    }

    public function test_penyewa_menunggak_lalu_pergi(): void
    {
        $this->as('pemilik');
        $ledger = app(Ledger::class);
        $c = Contact::create(['kind' => 'penyewa', 'name' => 'Les Uji', 'detail' => '', 'amount' => 2000000, 'biz' => 'sewa']);
        $this->form("deposit?id=$c->id", ['amount' => '500.000', 'method' => 'bank'])->assertOk();
        $this->form("tagih?id=$c->id", [])->assertOk();
        $this->form("tagih?id=$c->id", [])->assertStatus(422); // bulan yang sama
        $bill = $this->last()->key;
        $deposit = collect($ledger->outstanding('2-1200'))->firstWhere('contact_id', $c->id)['ref'];
        $this->form("kontak?id=$c->id", ['name' => 'Les Uji', 'amount' => '2.000.000', 'active' => '0'])->assertStatus(422);
        $this->form("pakaideposit?ref=$deposit", ['use' => $bill, 'amount' => '500.000', 'method' => 'bank'])->assertOk();
        $this->form("hapus?ref=$bill", ['amount' => '1.500.000', 'memo' => 'pindah tanpa kabar'])->assertOk();
        $this->assertEmpty(collect($ledger->outstanding())->where('contact_id', $c->id));
        $this->form("kontak?id=$c->id", ['name' => 'Les Uji', 'amount' => '2.000.000', 'active' => '0'])->assertOk();
        $this->assertBooksOk();
    }

    public function test_gaji_tidak_bisa_dibayar_dua_kali(): void
    {
        $this->as('admin');
        $c = Contact::create(['kind' => 'karyawan', 'name' => 'Uji', 'amount' => 1000000, 'biz' => 'edu']);
        $this->form("gaji?id=$c->id", ['method' => 'bank', 'bonus' => '50.000', 'cut' => ''])->assertOk();
        $this->form("gaji?id=$c->id", ['method' => 'bank', 'bonus' => '', 'cut' => ''])->assertStatus(422);
    }

    public function test_salah_catat_dibatalkan_dengan_jurnal_balik(): void
    {
        $this->as('pemilik');
        $toy = $this->toy();
        $this->sale($toy, 2)->assertOk();
        $sale = $this->last();
        $this->form("batal?id=$sale->id", ['memo' => ''])->assertStatus(422);
        $this->form("batal?id=$sale->id", ['memo' => 'salah barang'])->assertOk();
        $this->form("batal?id=$sale->id", ['memo' => 'dua kali'])->assertStatus(422);
        $this->assertSame([$toy->qty, $toy->value], [$toy->fresh()->qty, $toy->fresh()->value]);
        $this->assertNotNull(Entry::find($sale->id));
        $this->assertBooksOk();
    }

    public function test_barang_baru_gagal_stok_awal_tidak_meninggalkan_sisa(): void
    {
        $this->as('admin')->form('barang?jenis=mainan', ['name' => 'Puzzle Uji', 'sku' => 'UJI-1', 'uom' => 'pcs', 'price' => '50.000', 'min' => '2', 'qty' => '5', 'cost' => ''])->assertStatus(422);
        $this->assertDatabaseMissing('items', ['sku' => 'UJI-1']);
        $this->form('barang?jenis=mainan', ['name' => 'Puzzle Uji', 'sku' => 'UJI-1', 'uom' => 'pcs', 'price' => '50.000', 'min' => '2', 'qty' => '5', 'cost' => '30.000'])->assertOk();
        $this->form('barang?jenis=mainan', ['name' => 'Kembar', 'sku' => 'uji-1', 'uom' => 'pcs', 'price' => '1', 'min' => '', 'qty' => '', 'cost' => ''])->assertStatus(422);
        $this->assertDatabaseHas('items', ['sku' => 'UJI-1', 'qty' => 5000, 'value' => 150000]);
        $this->assertBooksOk();
    }

    public function test_jurnal_manual_harus_seimbang(): void
    {
        $this->as('admin');
        $rows = fn ($c) => ['memo' => 'setor ke bank', 'lines' => [['acc' => '1-1200', 'd' => '100.000', 'c' => ''], ['acc' => '1-1100', 'd' => '', 'c' => $c]]];
        $this->form('jurnal', $rows('90.000'))->assertStatus(422);
        $this->form('jurnal', $rows('100.000'))->assertOk();
        $this->form('jurnal', ['memo' => 'curang', 'lines' => [['acc' => '1-1400', 'd' => '5', 'c' => ''], ['acc' => '3-1000', 'd' => '', 'c' => '5']]])->assertStatus(422);
        $this->assertBooksOk();
    }
}
