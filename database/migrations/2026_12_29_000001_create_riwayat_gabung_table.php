<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Riwayat barang yang digabung ke satu lot (hasil gabung). Barang asal disembunyikan (gabung = Y) dan tidak dihitung lagi.
    public function up(): void
    {
        Schema::create('riwayat_gabung', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_hasil')->index();
            $table->unsignedBigInteger('id_asal')->unique();
            $table->string('no_nota', 50)->nullable();
            $table->string('nm_grade', 100)->nullable();
            $table->decimal('gr_asal', 12, 3)->default(0);
            $table->date('tgl_gabung');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_gabung');
    }
};
