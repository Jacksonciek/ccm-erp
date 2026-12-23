<?php

namespace Tests;

use App\Models\Entry;
use App\Models\Item;
use App\Models\User;
use App\Services\Guardian;
use Illuminate\Foundation\Testing\TestCase as Base;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Tiap tes berjalan di salinan database contoh yang dibuat dengan perintah aslinya. */
abstract class TestCase extends Base
{
    private static ?string $template = null;

    protected function setUp(): void
    {
        parent::setUp();
        $dir = storage_path('framework/testing');
        @mkdir($dir, recursive: true);
        config(['ccm.demo' => true, 'ccm.demo_password' => 'untuk-tes-saja', 'ccm.backup_dir' => "$dir/cadangan", 'ccm.backup_copy' => null]);
        if (! self::$template) {
            self::$template = "$dir/contoh.sqlite";
            touch(self::$template);
            file_put_contents(self::$template, '');
            $this->useDatabase(self::$template);
            $this->artisan('ccm:demo', ['--force' => true])->assertSuccessful();
            DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');
            DB::purge();
        }
        DB::purge();
        foreach (['', '-wal', '-shm'] as $x) {
            @unlink("$dir/tes.sqlite$x");
        }
        copy(self::$template, "$dir/tes.sqlite");
        $this->useDatabase("$dir/tes.sqlite");
    }

    protected function tearDown(): void
    {
        DB::purge();
        foreach (glob(storage_path('framework/testing/cadangan/*')) as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function useDatabase(string $file): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $file]);
        DB::purge();
    }

    protected function as(string $role): static
    {
        return $this->actingAs(User::firstWhere('role', $role));
    }

    /** Mengirim isian seperti browser. */
    protected function form(string $url, array $data, ?string $key = null)
    {
        return $this->postJson("/isian/$url", $data + ['_key' => $key ?? (string) Str::uuid(), 'date' => today()->toDateString()]);
    }

    protected function sale(Item $item, int $qty = 1, array $more = [])
    {
        return $this->postJson('/kasir', $more + ['key' => (string) Str::uuid(), 'user' => auth()->id(), 'date' => today()->toDateString(), 'method' => 'tunai', 'discount' => 0,
            'cart' => [['item_id' => $item->id, 'qty' => $qty, 'price' => $item->price]]]);
    }

    protected function toy(): Item
    {
        return Item::where('kind', 'mainan')->where('qty', '>=', 5000)->firstOrFail();
    }

    protected function last(): Entry
    {
        return Entry::orderByDesc('id')->firstOrFail();
    }

    protected function assertBooksOk(): void
    {
        $r = app(Guardian::class)->verify();
        $this->assertTrue($r['ok'], json_encode(array_filter($r['checks'], fn ($c) => ! $c['ok']), JSON_UNESCAPED_UNICODE));
    }
}
