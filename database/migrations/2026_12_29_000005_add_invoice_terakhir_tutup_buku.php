<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Pembelian sesudah tutup buku dikenali dari id nota terakhir saat saldo disimpan, bukan dari tanggalnya
    public function up(): void
    {
        Schema::table('tutup_buku', function (Blueprint $table) {
            $table->unsignedBigInteger('invoice_terakhir')->nullable()->after('hapus_rp');
        });
    }

    public function down(): void
    {
        Schema::table('tutup_buku', function (Blueprint $table) {
            $table->dropColumn('invoice_terakhir');
        });
    }
};
