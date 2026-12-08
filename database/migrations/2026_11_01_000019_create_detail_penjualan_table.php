<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_penjualan', function (Blueprint $table): void {
            $table->integer('id_detail_penjualan')->autoIncrement();
            $table->integer('id_penjualan');
            $table->integer('id_produk');
            $table->integer('jumlah');
            $table->decimal('harga_jual_satuan', 12, 2);
            $table->decimal('hpp_satuan', 12, 2)->nullable()->default(null);
            $table->decimal('subtotal', 12, 2);
            $table->primary('id_detail_penjualan');
            $table->index('id_penjualan', 'idx_detail_penjualan_penjualan');
            $table->index('id_produk', 'idx_detail_penjualan_produk');
            $table->foreign('id_penjualan', 'fk_detail_penjualan_penjualan')->references('id_penjualan')->on('penjualan')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_produk', 'fk_detail_penjualan_produk')->references('id_produk')->on('produk')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `detail_penjualan` ADD CONSTRAINT `chk_detail_penjualan_harga` CHECK (harga_jual_satuan >= 0);');
        DB::statement('ALTER TABLE `detail_penjualan` ADD CONSTRAINT `chk_detail_penjualan_jumlah` CHECK (jumlah > 0);');
        DB::statement('ALTER TABLE `detail_penjualan` ADD CONSTRAINT `chk_detail_penjualan_subtotal` CHECK (subtotal >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_penjualan');
    }
};
