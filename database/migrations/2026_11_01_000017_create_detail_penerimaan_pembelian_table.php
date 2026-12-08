<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_penerimaan_pembelian', function (Blueprint $table): void {
            $table->integer('id_detail_penerimaan')->autoIncrement();
            $table->integer('id_penerimaan');
            $table->integer('id_detail_pembelian_stok');
            $table->integer('jumlah');
            $table->integer('qty_tersisa');
            $table->primary('id_detail_penerimaan');
            $table->index('id_penerimaan', 'idx_detail_penerimaan_header');
            $table->index('id_detail_pembelian_stok', 'idx_detail_penerimaan_detail_pembelian');
            $table->index(['id_penerimaan', 'id_detail_penerimaan', 'qty_tersisa'], 'idx_detail_penerimaan_fifo');
            $table->foreign('id_detail_pembelian_stok', 'fk_detail_penerimaan_detail_pembelian')->references('id_detail_pembelian_stok')->on('detail_pembelian_stok')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_penerimaan', 'fk_detail_penerimaan_header')->references('id_penerimaan')->on('penerimaan_pembelian')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `detail_penerimaan_pembelian` ADD CONSTRAINT `chk_detail_penerimaan_jumlah` CHECK (jumlah >= 0);');
        DB::statement('ALTER TABLE `detail_penerimaan_pembelian` ADD CONSTRAINT `chk_detail_penerimaan_qty_tersisa` CHECK (qty_tersisa >= 0 AND qty_tersisa <= jumlah);');
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_penerimaan_pembelian');
    }
};
