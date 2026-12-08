<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penjualan', function (Blueprint $table): void {
            $table->integer('id_penjualan')->autoIncrement();
            $table->integer('id_pengguna');
            $table->string('kode_penjualan', 40);
            $table->dateTime('tanggal_penjualan');
            $table->decimal('total_harga', 12, 2);
            $table->enum('metode_pembayaran', ['qris', 'tunai']);
            $table->enum('status_pembayaran', ['pending', 'berhasil', 'dibatalkan']);
            $table->dateTime('waktu_pembayaran_berhasil')->nullable();
            $table->string('bukti_pembayaran', 255)->nullable();
            $table->primary('id_penjualan');
            $table->unique('kode_penjualan', 'uq_penjualan_kode');
            $table->index('id_pengguna', 'idx_penjualan_pengguna');
            $table->index('tanggal_penjualan', 'idx_penjualan_tanggal');
            $table->index(['status_pembayaran', 'waktu_pembayaran_berhasil'], 'idx_penjualan_laporan_pembayaran');
            $table->foreign('id_pengguna', 'fk_penjualan_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `penjualan` ADD CONSTRAINT `chk_penjualan_total` CHECK (total_harga >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('penjualan');
    }
};
