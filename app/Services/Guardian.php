<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Entry;
use App\Models\Item;
use App\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Menjaga data: memeriksa ulang seluruh buku, membuat cadangan, dan memulihkannya. */
class Guardian
{
    public function __construct(private Engine $engine) {}

    /** Menghitung ulang seluruh buku dari transaksi pertama, termasuk rantai sidik jari. */
    public function verify(): array
    {
        $result = $this->engine->run('verify', $this->stream(), timeout: 300);
        // Kepala rantai disimpan terpisah: transaksi terakhir yang hilang pun ketahuan.
        $previous = json_decode(Setting::read('last_check') ?? 'null', true);
        if ($previous && $previous['count'] > 0) {
            $same = Entry::whereKey($previous['count'])->value('hash') === $previous['last_hash'];
            $result['checks'][] = ['label' => 'Sama dengan pemeriksaan sebelumnya', 'ok' => $same, 'detail' => $same ? "Sampai transaksi ke-{$previous['count']}" : "Transaksi ke-{$previous['count']} berbeda atau hilang"];
            $result['ok'] = $result['ok'] && $same;
        }
        $result['at'] = now()->toDateTimeString();
        Setting::write($result['ok'] ? 'last_check' : 'failed_check', json_encode($result));
        if ($result['ok']) {
            Setting::write('failed_check', null);
        }

        return $result;
    }

    public static function status(): ?array
    {
        return json_decode(Setting::read('failed_check') ?? Setting::read('last_check') ?? 'null', true);
    }

    private function stream(): \Generator
    {
        $stock = Item::where('kind', '<>', 'menu')->get()->mapWithKeys(fn ($i) => [$i->id => [$i->name, $i->qty, $i->value]]);
        yield json_encode(['stock' => (object) $stock->all()])."\n";
        foreach (Entry::with('lines', 'moves')->lazyById(500) as $e) {
            yield json_encode([...Ledger::export($e), 'hash' => $e->hash], JSON_UNESCAPED_UNICODE)."\n";
        }
    }

    /** Membuat salinan database yang utuh walau aplikasi sedang dipakai, lalu membuktikan salinannya terbaca. */
    public function backup(string $reason = 'manual'): string
    {
        if (DB::getDriverName() !== 'sqlite') {
            throw new \RuntimeException('Cadangan otomatis hanya untuk SQLite. Untuk PostgreSQL atau Supabase, pakai pg_dump atau cadangan bawaan penyedianya.');
        }
        $dir = config('ccm.backup_dir');
        File::ensureDirectoryExists($dir);
        $file = $dir.DIRECTORY_SEPARATOR.'ccm-'.now()->format('Ymd-His-v').'.sqlite';
        DB::statement('VACUUM INTO ?', [$file]);
        $this->inspect($file, (int) Entry::max('id'));

        if ($copy = config('ccm.backup_copy')) {
            File::ensureDirectoryExists($copy);
            File::copy($file, $copy.DIRECTORY_SEPARATOR.basename($file));
        }
        foreach (array_slice($this->backups(), config('ccm.backup_keep')) as $old) {
            File::delete($old['path']);
        }
        AuditLog::note('Cadangan', basename($file)." ($reason)");

        return $file;
    }

    /** @return list<array{path: string, name: string, size: int, at: int}> terbaru lebih dulu */
    public function backups(): array
    {
        $files = glob(config('ccm.backup_dir').DIRECTORY_SEPARATOR.'ccm-*.sqlite') ?: [];
        rsort($files);

        return array_map(fn ($f) => ['path' => $f, 'name' => basename($f), 'size' => filesize($f), 'at' => filemtime($f)], $files);
    }

    /** Menolak berkas yang rusak sebelum berkas itu diandalkan. Mengembalikan jumlah transaksinya. */
    public function inspect(string $file, ?int $expected = null): int
    {
        try {
            $db = new \PDO('sqlite:'.$file, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $healthy = $db->query('PRAGMA integrity_check')->fetchColumn() === 'ok';
            $count = (int) $db->query('SELECT coalesce(max(id), 0) FROM entries')->fetchColumn();
        } catch (\PDOException) {
            $healthy = false;
            $count = 0;
        }
        if (! $healthy || ($expected !== null && $count !== $expected)) {
            throw new \RuntimeException('Berkas cadangan rusak atau tidak lengkap: '.basename($file));
        }

        return $count;
    }

    /** Mengganti database aktif dengan cadangan. Keadaan sekarang dicadangkan lebih dulu. */
    public function restore(string $file): int
    {
        $count = $this->inspect($file);
        $target = DB::getDatabaseName();
        if (is_file($target)) {
            $this->backup('sebelum pemulihan');
            DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');
        }
        DB::disconnect();
        File::delete([$target.'-wal', $target.'-shm']);
        File::copy($file, $target);
        DB::reconnect();
        Artisan::call('migrate', ['--force' => true]); // cadangan lama mungkin belum punya tabel terbaru
        AuditLog::note('Pemulihan', basename($file)." ($count transaksi)");

        return $count;
    }
}
