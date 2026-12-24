<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Roster;
use App\Models\Store;
use App\Services\Guardian;
use App\Services\Rosters;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JadwalTest extends TestCase
{
    private Contact $budi;

    protected function setUp(): void
    {
        parent::setUp();
        // Pertengahan tahun, supaya hitungan jatah cuti per tahun tidak bergantung pada tanggal tes dijalankan.
        $this->travelTo(today()->setDate(2027, 6, 16)->setTime(10, 0)); // Rabu
        Roster::query()->delete();
        Store::query()->update(['starts' => '09:00', 'ends' => '17:00']);
        $this->budi = Contact::create(['kind' => 'karyawan', 'name' => 'Budi Uji', 'amount' => 3000000, 'biz' => 'edu', 'leave_days' => 3]);
        $this->as('admin');
    }

    private function plan(string $from, string $to, array $places = []): array
    {
        $data = ['from' => $from, 'to' => $to];
        foreach (range(1, 7) as $i) {
            $data["d$i"] = $places[$i] ?? ($i === 7 ? 'libur' : 1);
        }

        return $data;
    }

    private function on(string $date): ?Roster
    {
        return Roster::with('store')->firstWhere(['contact_id' => $this->budi->id, 'date' => $date]);
    }

    public function test_pola_mingguan_di_beberapa_toko(): void
    {
        $this->form("susun?id={$this->budi->id}", $this->plan('2027-06-21', '2027-07-04', [2 => 2, 3 => 3]))->assertOk();
        $this->assertSame(14, Roster::count());
        $this->assertSame('Dijadwalkan, Edu Creative 09.00–17.00', $this->on('2027-06-21')->text());
        $this->assertSame('Dijadwalkan, Nasimura 09.00–17.00', $this->on('2027-06-29')->text());
        $this->assertSame('Dijadwalkan, Boothcin 09.00–17.00', $this->on('2027-06-30')->text());
        $this->assertSame('Libur', $this->on('2027-07-04')->text());
        $this->get('/jadwal?minggu=2027-06-23')->assertOk()->assertSee('Budi Uji')->assertSee('21 Jun sampai 27 Jun 2027');
    }

    public function test_menyusun_ulang_tidak_menghapus_cuti_dan_absen(): void
    {
        Rosters::put($this->budi, ['2027-06-14'], 'hadir', 1);
        Rosters::put($this->budi, ['2027-06-17'], 'cuti');
        $this->form("susun?id={$this->budi->id}", $this->plan('2027-06-14', '2027-06-20', array_fill(1, 7, 2)))->assertOk()->assertSee('2 hari yang sudah berisi');
        $this->assertSame('Hadir, Edu Creative 09.00–17.00', $this->on('2027-06-14')->text());
        $this->assertSame('cuti', $this->on('2027-06-17')->status);
        $this->assertSame('Dijadwalkan, Nasimura 09.00–17.00', $this->on('2027-06-18')->text());
    }

    public function test_cuti_melewati_hari_libur_dan_dibatasi_jatah(): void
    {
        $this->form("susun?id={$this->budi->id}", $this->plan('2027-06-18', '2027-06-27'))->assertOk();
        $leave = fn ($from, $to, $status = 'cuti') => $this->form('cuti', ['contact_id' => $this->budi->id, 'status' => $status, 'from' => $from, 'to' => $to, 'note' => 'acara keluarga']);
        $leave('2027-06-19', '2027-06-21')->assertOk()->assertSee('2 hari'); // Minggu tetap libur
        $this->assertSame('libur', $this->on('2027-06-20')->status);
        $this->assertSame(1, Rosters::leaveLeft($this->budi, 2027));

        $leave('2027-06-22', '2027-06-24')->assertStatus(422)->assertSee('Jatah cuti');
        $this->assertSame('jadwal', $this->on('2027-06-22')->status); // gagal satu, batal semua
        $leave('2027-06-22', '2027-06-24', 'izin')->assertOk();
        $leave('2028-01-03', '2028-01-05')->assertOk(); // jatah tahun baru
        $leave('2027-06-27', '2027-06-27')->assertStatus(422);
        $leave('2027-06-30', '2027-06-29')->assertStatus(422);
        $leave('2027-02-30', '2027-03-01')->assertStatus(422);
    }

    public function test_cuti_ditolak_bila_sudah_hadir(): void
    {
        Rosters::put($this->budi, ['2027-06-15'], 'hadir', 1);
        $this->form('cuti', ['contact_id' => $this->budi->id, 'status' => 'cuti', 'from' => '2027-06-14', 'to' => '2027-06-16'])->assertStatus(422)->assertSee('sudah tercatat hadir');
        $this->assertSame(1, Roster::count());
    }

    public function test_absen_harian(): void
    {
        $ani = Contact::create(['kind' => 'karyawan', 'name' => 'Ani Uji', 'amount' => 3000000, 'biz' => 'nasi']);
        Rosters::put($this->budi, ['2027-06-16', '2027-06-17'], 'jadwal', 1);
        Rosters::put($ani, ['2027-06-16'], 'jadwal', 2);
        $this->form('absen?tanggal=2027-06-16', ["k{$this->budi->id}" => 'hadir', "k$ani->id" => 'alpa'])->assertOk();
        $this->assertSame('hadir', $this->on('2027-06-16')->status);
        $this->assertSame('Alpa, Nasimura', Roster::firstWhere('contact_id', $ani->id)->text()); // toko yang kekurangan tetap terlihat
        $this->assertSame(1, AuditLog::where('action', 'Isi absen')->count());

        $this->get('/isian/absen?tanggal=2027-06-17')->assertNotFound(); // besok belum bisa
        $this->form("hari?id={$this->budi->id}&tanggal=2027-06-17", ['status' => 'hadir', 'store_id' => 1])->assertStatus(422);
        $this->get('/jadwal/rekap?bulan=2027-06')->assertOk()->assertSee('Ani Uji');
        $this->get("/isian/gaji?id=$ani->id&bulan=2027-06")->assertOk()->assertSee('alpa 1 hari');
    }

    public function test_ubah_dan_kosongkan_satu_hari(): void
    {
        $url = "hari?id={$this->budi->id}&tanggal=2027-06-18";
        $this->form($url, ['status' => 'jadwal', 'store_id' => ''])->assertStatus(422)->assertSee('Pilih tokonya');
        $this->form($url, ['status' => 'jadwal', 'store_id' => 3])->assertOk();
        $this->assertSame('Dijadwalkan, Boothcin 09.00–17.00', $this->on('2027-06-18')->text());
        $this->form($url, ['status' => 'kosong'])->assertOk();
        $this->assertNull($this->on('2027-06-18'));
        $this->assertStringContainsString('Dijadwalkan, Boothcin 09.00–17.00 menjadi kosong', AuditLog::where('action', 'Ubah jadwal')->latest('id')->first()->detail);
    }

    public function test_jam_jadwal(): void
    {
        $this->form("susun?id={$this->budi->id}", $this->plan('2027-06-21', '2027-06-27') + ['starts' => '14:00', 'ends' => '20:30'])->assertOk();
        $this->assertSame('Dijadwalkan, Edu Creative 14.00–20.30', $this->on('2027-06-21')->text());
        $this->form("susun?id={$this->budi->id}", $this->plan('2027-06-21', '2027-06-27'))->assertOk(); // dikosongkan: kembali ke jam toko
        $this->assertSame('Dijadwalkan, Edu Creative 09.00–17.00', $this->on('2027-06-21')->text());
        foreach ([['20:00', '14:00'], ['09:00', '09:00'], ['18:00', ''], ['25:00', '26:00'], ['9', '17:00']] as [$a, $b]) {
            $this->form("susun?id={$this->budi->id}", $this->plan('2027-06-21', '2027-06-27') + ['starts' => $a, 'ends' => $b])->assertStatus(422);
        }
        $this->assertSame('Dijadwalkan, Edu Creative 09.00–17.00', $this->on('2027-06-21')->text());
        $this->form('toko?id=1', ['name' => 'Edu Creative', 'starts' => '17:00', 'ends' => '09:00', 'active' => '1'])->assertStatus(422);
    }

    public function test_jam_datang_dan_pulang(): void
    {
        $id = $this->budi->id;
        Rosters::put($this->budi, ['2027-06-15', '2027-06-16'], 'jadwal', 1);
        $url = 'absen?tanggal=2027-06-15';
        $this->form($url, ["k$id" => 'hadir', "a$id" => '09:14'])->assertOk();
        $this->assertSame(14, $this->on('2027-06-15')->late());
        $this->assertSame(0, $this->on('2027-06-15')->worked());
        $this->get('/jadwal')->assertSee('Terlambat 14 mnt')->assertSee('masuk 09.14');
        $this->refreshApplicationAlerts();
        $this->get('/pemberitahuan')->assertSee('Jam pulang belum diisi: 1 orang sejak 15 Jun');

        $this->form($url, ["k$id" => 'hadir', "a$id" => '09:14', "b$id" => '08:00'])->assertStatus(422);
        $this->form($url, ["k$id" => 'hadir', "a$id" => '', "b$id" => '17:00'])->assertStatus(422);
        $this->form($url, ["k$id" => 'hadir', "a$id" => '09:14', "b$id" => '17:44'])->assertOk();
        $this->assertSame(510, $this->on('2027-06-15')->worked());
        $this->assertSame('09:00', $this->on('2027-06-15')->starts); // jam jadwal tidak ikut berubah
        $this->get('/jadwal/rekap?bulan=2027-06')->assertSee('8,5')->assertSee('1 kali');
        $this->get("/isian/gaji?id=$id&bulan=2027-06")->assertSee('bekerja 8,5 jam, terlambat 1 kali');

        // Ternyata tidak masuk: jamnya ikut hilang.
        $this->form($url, ["k$id" => 'sakit', "a$id" => '09:14', "b$id" => '17:44'])->assertOk();
        $this->assertNull($this->on('2027-06-15')->came_at);
        $this->as('kasir')->get('/jadwal')->assertSee('09.00–17.00')->assertDontSee('Terlambat');
    }

    public function test_giliran_sore_belum_dianggap_hadir(): void
    {
        $default = fn () => preg_match('/name="k'.$this->budi->id.'".*?value="(\w+)"\s+selected/s', $this->get('/isian/absen')->getContent(), $m) ? $m[1] : null;
        Rosters::put($this->budi, ['2027-06-16'], 'jadwal', 1, time: ['starts' => '14:00', 'ends' => '20:00']); // sekarang 10.00
        $this->assertSame('jadwal', $default());
        $this->travelTo(today()->setTime(13, 45));
        $this->assertSame('hadir', $default());
    }

    public function test_karyawan_keluar_hilang_dari_jadwal_berikutnya(): void
    {
        Rosters::put($this->budi, ['2027-06-15'], 'hadir', 1);
        Rosters::put($this->budi, ['2027-06-17', '2027-06-18'], 'jadwal', 1);
        $this->form("kontak?id={$this->budi->id}", ['name' => 'Budi Uji', 'biz' => 'edu', 'amount' => '3.000.000', 'leave_days' => '3', 'active' => '0'])->assertOk();
        $this->assertSame(['2027-06-15'], Roster::pluck('date')->all());
        $this->form("hari?id={$this->budi->id}&tanggal=2027-06-18", ['status' => 'jadwal', 'store_id' => 1])->assertStatus(422);
        $this->get('/jadwal')->assertOk()->assertSee('Tidak aktif lagi');
    }

    public function test_toko(): void
    {
        $this->form('toko', ['name' => 'Cabang Dua', 'starts' => '10:00', 'ends' => '22:00'])->assertOk();
        $this->form('toko', ['name' => 'cabang dua', 'starts' => '10:00', 'ends' => '22:00'])->assertStatus(422);
        $s = Store::firstWhere('name', 'Cabang Dua');
        Rosters::put($this->budi, ['2027-06-17'], 'jadwal', $s->id);
        $this->form("toko?id=$s->id", ['name' => 'Cabang Dua', 'starts' => '10:00', 'ends' => '22:00', 'active' => '0'])->assertStatus(422)->assertSee('Masih ada yang dijadwalkan');
        $this->assertSame('Dijadwalkan, Cabang Dua 10.00–22.00', $this->on('2027-06-17')->text());
        Rosters::put($this->budi, ['2027-06-17'], 'libur');
        $this->assertNull($this->on('2027-06-17')->starts);
        $this->form("toko?id=$s->id", ['name' => 'Cabang Dua', 'starts' => '10:00', 'ends' => '22:00', 'active' => '0'])->assertOk();
        $this->form("hari?id={$this->budi->id}&tanggal=2027-06-18", ['status' => 'jadwal', 'store_id' => $s->id])->assertStatus(422);
    }

    public function test_diingatkan_toko_kosong_dan_absen_terlewat(): void
    {
        $this->get('/pemberitahuan')->assertDontSee('yang jaga')->assertDontSee('Absen belum diisi'); // fitur belum dipakai: tidak mengganggu
        Rosters::put($this->budi, ['2027-06-15', '2027-06-17'], 'jadwal', 1);
        $this->refreshApplicationAlerts();
        $this->get('/pemberitahuan')->assertSee('Besok belum ada yang jaga di Nasimura')->assertDontSee('yang jaga di Edu Creative')->assertSee('Absen belum diisi: 1 jadwal sejak 15 Jun');
    }

    public function test_kasir_hanya_melihat_tanpa_alasan(): void
    {
        Rosters::put($this->budi, ['2027-06-16'], 'sakit', note: 'demam berdarah');
        $this->as('kasir')->get('/jadwal')->assertOk()->assertSee('Budi Uji')->assertSee('Tidak masuk')->assertDontSee('Sakit')->assertDontSee('demam')->assertDontSee('/isian/hari');
        foreach (['/jadwal/rekap', '/isian/cuti', '/isian/susun', '/isian/absen', '/isian/toko', "/isian/hari?id={$this->budi->id}&tanggal=2027-06-16"] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->form('cuti', ['contact_id' => $this->budi->id, 'status' => 'cuti', 'from' => '2027-06-17', 'to' => '2027-06-17'])->assertForbidden();
    }

    public function test_cadangan_sebelum_ada_jadwal_tetap_bisa_dipulihkan(): void
    {
        $guardian = app(Guardian::class);
        $file = $guardian->backup();
        $old = new \PDO("sqlite:$file");
        $old->exec("DROP TABLE rosters; DROP TABLE stores; ALTER TABLE contacts DROP COLUMN leave_days; DELETE FROM migrations WHERE migration LIKE '%roster%'");
        unset($old);
        $this->travel(1)->minutes(); // nama cadangan memakai jam, dan jam tes ini berhenti
        $guardian->restore($file);
        $this->assertSame(3, Store::count());
        $this->get('/jadwal')->assertOk();
        $this->assertSame(0, DB::table('rosters')->count());
    }

    /** Daftar pemberitahuan diingat selama satu permintaan; tes memakai satu aplikasi untuk beberapa permintaan. */
    private function refreshApplicationAlerts(): void
    {
        $this->app->forgetScopedInstances();
    }
}
