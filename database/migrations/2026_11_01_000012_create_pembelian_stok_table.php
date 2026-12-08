<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembelian_stok', function (Blueprint $table): void {
            $table->integer('id_pembelian_stok')->autoIncrement();
            $table->integer('id_permintaan');
            $table->integer('id_supplier_produk');
            $table->integer('id_pengguna');
            $table->string('kode_pembelian', 40);
            $table->dateTime('tanggal_pembelian');
            $table->enum('metode_pembayaran', ['tunai', 'transfer']);
            $table->enum('status_pembayaran', ['belum_lunas', 'lunas']);
            $table->decimal('total_harga', 12, 2);
            $table->string('bukti_pembayaran', 255)->nullable();
            $table->string('bukti_nota', 255)->nullable();
            $table->dateTime('tanggal_pelunasan')->nullable();
            $table->integer('id_pelunas')->nullable();
            $table->enum('status_penerimaan', ['belum_diterima', 'diterima_sebagian', 'selesai_diterima'])->default('belum_diterima');
            $table->enum('status_pembelian', ['draft', 'dipesan', 'dibatalkan'])->default('draft');
            $table->dateTime('tanggal_pembatalan')->nullable();
            $table->integer('id_pembatal')->nullable();
            $table->text('alasan_pembatalan')->nullable();
            $table->primary('id_pembelian_stok');
            $table->unique('kode_pembelian', 'uq_pembelian_stok_kode');
            $table->index('id_permintaan', 'idx_pembelian_stok_permintaan');
            $table->index('id_supplier_produk', 'idx_pembelian_stok_supplier');
            $table->index('id_pengguna', 'idx_pembelian_stok_pengguna');
            $table->index('status_pembelian', 'idx_pembelian_stok_status');
            $table->index('id_pembatal', 'idx_pembelian_stok_pembatal');
            $table->index('id_pelunas', 'idx_pembelian_stok_pelunas');
            $table->foreign('id_pengguna', 'fk_pembelian_stok_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_permintaan', 'fk_pembelian_stok_permintaan')->references('id_permintaan')->on('permintaan_pembelian')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_supplier_produk', 'fk_pembelian_stok_supplier')->references('id_supplier_produk')->on('supplier_produk')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_pelunas', 'fk_pembelian_stok_pelunas')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_pembatal', 'fk_pembelian_stok_pembatal')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `pembelian_stok` ADD CONSTRAINT `chk_pembelian_stok_total` CHECK (total_harga >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('pembelian_stok');
    }
};
