<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        DB::table('stores')->insert(array_map(fn ($n) => ['name' => $n, 'created_at' => now(), 'updated_at' => now()], ['Edu Creative', 'Nasimura', 'Boothcin']));

        // Satu baris = keadaan satu karyawan pada satu tanggal.
        Schema::create('rosters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contact_id')->constrained();
            $t->date('date')->index();
            $t->string('status', 10);
            $t->foreignId('store_id')->nullable()->constrained();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained(); // yang terakhir mengubah
            $t->timestamps();
            $t->unique(['contact_id', 'date']);
        });

        Schema::table('contacts', fn (Blueprint $t) => $t->unsignedSmallInteger('leave_days')->default(12)); // jatah cuti per tahun
    }

    public function down(): void
    {
        Schema::dropIfExists('rosters');
        Schema::dropIfExists('stores');
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('leave_days'));
    }
};
