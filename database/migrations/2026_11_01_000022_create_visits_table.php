<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table): void {
            $table->integer('id_visit')->autoIncrement();
            $table->integer('id_pengguna');
            $table->string('kode_visit', 40);
            $table->dateTime('tanggal_kunjungan');
            $table->decimal('biaya_masuk', 12, 2);
            $table->dateTime('waktu_pembayaran_berhasil')->nullable();
            $table->enum('metode_pembayaran', ['qris', 'tunai'])->nullable();
            $table->enum('status_pembayaran', ['pending', 'berhasil', 'dibatalkan'])->nullable();
            $table->string('bukti_pembayaran', 255)->nullable();
            $table->primary('id_visit');
            $table->unique('kode_visit', 'uq_visits_kode');
            $table->index('id_pengguna', 'idx_visits_pengguna');
            $table->index('tanggal_kunjungan', 'idx_visits_tanggal');
            $table->index(['status_pembayaran', 'waktu_pembayaran_berhasil'], 'idx_visits_laporan_pembayaran');
            $table->foreign('id_pengguna', 'fk_visits_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `visits` ADD CONSTRAINT `chk_visits_biaya` CHECK (biaya_masuk >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
