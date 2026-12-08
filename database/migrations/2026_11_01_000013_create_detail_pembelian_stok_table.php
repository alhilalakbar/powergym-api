<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_pembelian_stok', function (Blueprint $table): void {
            $table->integer('id_detail_pembelian_stok')->autoIncrement();
            $table->integer('id_pembelian_stok');
            $table->integer('id_produk');
            $table->integer('jumlah');
            $table->decimal('harga_beli_satuan', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->primary('id_detail_pembelian_stok');
            $table->index('id_pembelian_stok', 'idx_detail_pembelian_header');
            $table->index('id_produk', 'idx_detail_pembelian_produk');
            $table->unique(['id_pembelian_stok', 'id_produk'], 'uq_detail_pembelian_produk');
            $table->foreign('id_pembelian_stok', 'fk_detail_pembelian_header')->references('id_pembelian_stok')->on('pembelian_stok')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_produk', 'fk_detail_pembelian_produk')->references('id_produk')->on('produk')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `detail_pembelian_stok` ADD CONSTRAINT `chk_detail_pembelian_harga` CHECK (harga_beli_satuan >= 0);');
        DB::statement('ALTER TABLE `detail_pembelian_stok` ADD CONSTRAINT `chk_detail_pembelian_jumlah` CHECK (jumlah > 0);');
        DB::statement('ALTER TABLE `detail_pembelian_stok` ADD CONSTRAINT `chk_detail_pembelian_subtotal` CHECK (subtotal >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_pembelian_stok');
    }
};
