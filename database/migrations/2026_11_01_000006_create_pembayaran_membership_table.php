<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembayaran_membership', function (Blueprint $table): void {
            $table->integer('id_pembayaran_membership')->autoIncrement();
            $table->integer('id_membership');
            $table->integer('id_pengguna');
            $table->string('kode_pembayaran_membership', 40);
            $table->dateTime('tanggal_pembayaran');
            $table->decimal('jumlah_pembayaran', 12, 2);
            $table->enum('metode_pembayaran', ['qris', 'tunai']);
            $table->enum('status_pembayaran', ['pending', 'berhasil', 'dibatalkan']);
            $table->dateTime('waktu_pembayaran_berhasil')->nullable();
            $table->string('bukti_pembayaran', 255)->nullable();
            $table->primary('id_pembayaran_membership');
            $table->unique('kode_pembayaran_membership', 'uq_pembayaran_membership_kode');
            $table->index('id_membership', 'idx_pembayaran_membership_membership');
            $table->index('id_pengguna', 'idx_pembayaran_membership_pengguna');
            $table->index(['status_pembayaran', 'waktu_pembayaran_berhasil'], 'idx_pembayaran_membership_laporan_pembayaran');
            $table->foreign('id_membership', 'fk_pembayaran_membership_membership')->references('id_membership')->on('membership')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_pengguna', 'fk_pembayaran_membership_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `pembayaran_membership` ADD CONSTRAINT `chk_pembayaran_membership_jumlah` CHECK (jumlah_pembayaran >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('pembayaran_membership');
    }
};
