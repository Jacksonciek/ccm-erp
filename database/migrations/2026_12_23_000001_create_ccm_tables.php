<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role', 10);
            $t->boolean('active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);
            $t->string('name');
            $t->string('detail')->default('');
            $t->bigInteger('amount')->default(0); // sewa atau gaji pokok per bulan
            $t->string('biz', 5)->default('umum');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // Rupiah bulat. Jumlah barang disimpan dalam seperseribu satuan: 1.500 = 1,5 kg.
        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 40)->unique();
            $t->string('name');
            $t->string('kind', 10);
            $t->string('biz', 5);
            $t->string('uom', 20);
            $t->bigInteger('price')->default(0);
            $t->bigInteger('min')->default(0);
            $t->bigInteger('qty')->default(0);
            $t->bigInteger('value')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('ingredients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('menu_id')->constrained('items');
            $t->foreignId('item_id')->constrained('items');
            $t->bigInteger('qty');
            $t->unique(['menu_id', 'item_id']);
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->dateTime('opened_at');
            $t->bigInteger('opening');
            $t->dateTime('closed_at')->nullable();
            $t->bigInteger('expected')->nullable();
            $t->bigInteger('counted')->nullable();
            $t->string('note')->nullable();
        });

        Schema::create('entries', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary(); // nomor urut tanpa lompatan, ikut dijaga hash
            $t->string('key', 64)->unique();         // transaksi yang terkirim dua kali tercatat sekali
            $t->string('kind', 12);
            $t->date('date')->index();
            $t->string('memo', 500);
            $t->foreignId('user_id')->nullable()->constrained();
            $t->foreignId('contact_id')->nullable()->constrained();
            $t->string('period', 7)->nullable();
            $t->unsignedBigInteger('parent_id')->nullable()->index();
            $t->unsignedBigInteger('reversal_of')->nullable()->unique();
            $t->foreignId('shift_id')->nullable()->constrained();
            $t->text('meta'); // teks mentah dari mesin Rust; jangan ditulis ulang karena ikut di-hash
            $t->string('flow_section', 12);
            $t->string('flow_label', 60);
            $t->bigInteger('cash');
            $t->string('hash', 64);
            $t->dateTime('created_at');
            $t->index(['kind', 'contact_id', 'period']);
        });

        Schema::create('lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->constrained();
            $t->string('acc', 6);
            $t->string('biz', 5);
            $t->bigInteger('d')->default(0);
            $t->bigInteger('c')->default(0);
            $t->string('ref', 80)->nullable()->index();
            $t->index(['acc', 'd', 'c']);
        });

        Schema::create('moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entry_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->bigInteger('qty');
            $t->bigInteger('value');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->text('value')->nullable();
        });
        // Baris yang dikunci selama satu transaksi dicatat (untuk MySQL dan PostgreSQL).
        DB::table('settings')->insert(['key' => 'ledger']);

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action', 60);
            $t->text('detail');
            $t->string('ip', 45)->nullable();
            $t->dateTime('created_at')->index();
        });

        $this->freeze();
    }

    /** Catatan yang sudah tersimpan tidak bisa diubah atau dihapus, bahkan dari luar aplikasi. */
    private function freeze(): void
    {
        $driver = DB::getDriverName();
        $message = 'Catatan tidak boleh diubah atau dihapus. Buat jurnal balik.';
        if ($driver === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION ccm_freeze() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION '$message'; END \$\$ LANGUAGE plpgsql");
        }
        foreach (['entries', 'lines', 'moves', 'audit_logs'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $event) {
                $name = "{$table}_no_".strtolower($event);
                DB::unprepared(match ($driver) {
                    'sqlite' => "CREATE TRIGGER $name BEFORE $event ON $table BEGIN SELECT RAISE(ABORT, '$message'); END",
                    'pgsql' => "CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW EXECUTE FUNCTION ccm_freeze()",
                    default => "CREATE TRIGGER $name BEFORE $event ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$message'",
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['audit_logs', 'settings', 'moves', 'lines', 'entries', 'shifts', 'ingredients', 'items', 'contacts', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
