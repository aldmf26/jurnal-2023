<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // perpindahan_gudang: setiap barang yang pindah gudang lewat aplikasi, dengan tanggal pindahnya
    // tutup_buku: saldo per kategori pada tanggal tutup buku; periode berikutnya mulai dari saldo ini
    public function up(): void
    {
        Schema::create('perpindahan_gudang', function (Blueprint $table) {
            $table->id();
            $table->date('tgl')->index();
            $table->unsignedBigInteger('id_buku_campur')->index();
            $table->string('dari', 20)->nullable();
            $table->string('ke', 20);
            $table->decimal('gr', 14, 3)->default(0);
            $table->decimal('rupiah', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('tutup_buku', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->unique();
            $table->decimal('bk_gr', 14, 3)->default(0);
            $table->decimal('bk_rp', 18, 2)->default(0);
            $table->decimal('belum_gr', 14, 3)->default(0);
            $table->decimal('belum_rp', 18, 2)->default(0);
            $table->decimal('proses_gr', 14, 3)->default(0);
            $table->decimal('proses_rp', 18, 2)->default(0);
            $table->decimal('reject_gr', 14, 3)->default(0);
            $table->decimal('reject_rp', 18, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutup_buku');
        Schema::dropIfExists('perpindahan_gudang');
    }
};
