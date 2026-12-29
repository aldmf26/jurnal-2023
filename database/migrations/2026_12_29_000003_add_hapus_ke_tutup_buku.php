<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Barang hapus (gabung = Y) juga ikut saldo tutup buku, supaya totalnya sama dengan sisi kanan laporan
    public function up(): void
    {
        Schema::table('tutup_buku', function (Blueprint $table) {
            $table->decimal('hapus_gr', 14, 3)->default(0)->after('reject_rp');
            $table->decimal('hapus_rp', 18, 2)->default(0)->after('hapus_gr');
        });
    }

    public function down(): void
    {
        Schema::table('tutup_buku', function (Blueprint $table) {
            $table->dropColumn(['hapus_gr', 'hapus_rp']);
        });
    }
};
