<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permintaan_pembelian', function (Blueprint $table): void {
            $table->integer('id_permintaan')->autoIncrement();
            $table->integer('id_pengaju');
            $table->integer('id_penyetuju')->nullable();
            $table->string('kode_permintaan', 40);
            $table->dateTime('tanggal_permintaan');
            $table->enum('status_permintaan', ['pending', 'disetujui', 'ditolak']);
            $table->dateTime('tanggal_persetujuan')->nullable();
            $table->text('alasan')->nullable();
            $table->text('catatan')->nullable();
            $table->primary('id_permintaan');
            $table->unique('kode_permintaan', 'uq_permintaan_kode');
            $table->index('id_pengaju', 'idx_permintaan_pengaju');
            $table->index('id_penyetuju', 'idx_permintaan_penyetuju');
            $table->foreign('id_pengaju', 'fk_permintaan_pengaju')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_penyetuju', 'fk_permintaan_penyetuju')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permintaan_pembelian');
    }
};
