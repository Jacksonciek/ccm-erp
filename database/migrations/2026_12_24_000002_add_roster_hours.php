<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Jam disimpan sebagai teks "09:00". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->string('starts', 5)->default('09:00'); // jam kerja yang biasa di toko itu
            $t->string('ends', 5)->default('17:00');
        });
        Schema::table('rosters', function (Blueprint $t) {
            $t->string('starts', 5)->nullable(); // menurut jadwal
            $t->string('ends', 5)->nullable();
            $t->string('came_at', 5)->nullable(); // yang sebenarnya
            $t->string('left_at', 5)->nullable();
        });
        DB::table('rosters')->whereNotNull('store_id')->update(['starts' => '09:00', 'ends' => '17:00']);
    }

    public function down(): void
    {
        Schema::table('rosters', fn (Blueprint $t) => $t->dropColumn(['starts', 'ends', 'came_at', 'left_at']));
        Schema::table('stores', fn (Blueprint $t) => $t->dropColumn(['starts', 'ends']));
    }
};
