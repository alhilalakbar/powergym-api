<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('detail_stok_awal', function (Blueprint $table): void {
            $table->integer('id_detail_stok_awal')->autoIncrement();
            $table->integer('id_stok_awal');
            $table->integer('id_produk');
            $table->integer('jumlah');
            $table->decimal('harga_perolehan_satuan', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->integer('qty_tersisa');
            $table->primary('id_detail_stok_awal');
            $table->unique(['id_stok_awal', 'id_produk'], 'uq_detail_stok_awal_produk');
            $table->index('id_produk', 'idx_detail_stok_awal_produk');
            $table->foreign('id_stok_awal', 'fk_detail_stok_awal_header')->references('id_stok_awal')->on('stok_awal')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_produk', 'fk_detail_stok_awal_produk')->references('id_produk')->on('produk')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement("ALTER TABLE `detail_stok_awal` ADD CONSTRAINT `chk_detail_stok_awal_harga` CHECK (harga_perolehan_satuan >= 0);");
        DB::statement("ALTER TABLE `detail_stok_awal` ADD CONSTRAINT `chk_detail_stok_awal_jumlah` CHECK (jumlah > 0);");
        DB::statement("ALTER TABLE `detail_stok_awal` ADD CONSTRAINT `chk_detail_stok_awal_qty` CHECK (qty_tersisa >= 0 AND qty_tersisa <= jumlah);");
        DB::statement("ALTER TABLE `detail_stok_awal` ADD CONSTRAINT `chk_detail_stok_awal_subtotal` CHECK (subtotal >= 0);");
    }
    public function down(): void { Schema::dropIfExists('detail_stok_awal'); }
};
