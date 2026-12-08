<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produk', function (Blueprint $table): void {
            $table->integer('id_produk')->autoIncrement();
            $table->integer('id_kategori_produk');
            $table->string('kode_produk', 40);
            $table->string('nama_produk', 150);
            $table->decimal('harga', 12, 2);
            $table->integer('stok')->default(0);
            $table->integer('stok_minimum')->default(0);
            $table->integer('stok_maksimum');
            $table->enum('status_produk', ['aktif', 'nonaktif']);
            $table->primary('id_produk');
            $table->unique('kode_produk', 'uq_produk_kode');
            $table->index('id_kategori_produk', 'idx_produk_kategori');
            $table->foreign('id_kategori_produk', 'fk_produk_kategori')->references('id_kategori_produk')->on('kategori_produk')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `produk` ADD CONSTRAINT `chk_produk_harga` CHECK (harga >= 0);');
        DB::statement('ALTER TABLE `produk` ADD CONSTRAINT `chk_produk_stok` CHECK (stok >= 0);');
        DB::statement('ALTER TABLE `produk` ADD CONSTRAINT `chk_produk_stok_minimum` CHECK (stok_minimum >= 0);');
        DB::statement('ALTER TABLE `produk` ADD CONSTRAINT `chk_produk_stok_maksimum` CHECK (stok_maksimum >= 1);');
        DB::statement('ALTER TABLE `produk` ADD CONSTRAINT `chk_produk_stok_maksimum_minimum` CHECK (stok_maksimum >= stok_minimum);');
    }

    public function down(): void
    {
        Schema::dropIfExists('produk');
    }
};
