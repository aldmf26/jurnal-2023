<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Barang di gudang selain bk disembunyikan dari tab gudang dan Laporan Stok, tanpa mengubah gudangnya
    public function up(): void
    {
        Schema::table('buku_campur', function (Blueprint $table) {
            $table->boolean('tersembunyi')->default(false)->after('gudang');
        });
    }

    public function down(): void
    {
        Schema::table('buku_campur', function (Blueprint $table) {
            $table->dropColumn('tersembunyi');
        });
    }
};
