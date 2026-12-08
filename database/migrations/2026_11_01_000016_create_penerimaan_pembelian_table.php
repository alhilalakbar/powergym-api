<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerimaan_pembelian', function (Blueprint $table): void {
            $table->integer('id_penerimaan')->autoIncrement();
            $table->integer('id_pembelian_stok');
            $table->integer('id_penerima');
            $table->string('kode_penerimaan', 40);
            $table->dateTime('tanggal_penerimaan');
            $table->text('catatan')->nullable();
            $table->primary('id_penerimaan');
            $table->unique('kode_penerimaan', 'uq_penerimaan_kode');
            $table->index('id_pembelian_stok', 'idx_penerimaan_pembelian');
            $table->index('id_penerima', 'idx_penerimaan_penerima');
            $table->index('tanggal_penerimaan', 'idx_penerimaan_tanggal');
            $table->foreign('id_pembelian_stok', 'fk_penerimaan_pembelian')->references('id_pembelian_stok')->on('pembelian_stok')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_penerima', 'fk_penerimaan_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerimaan_pembelian');
    }
};
