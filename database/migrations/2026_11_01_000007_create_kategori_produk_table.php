<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kategori_produk', function (Blueprint $table): void {
            $table->integer('id_kategori_produk')->autoIncrement();
            $table->string('nama_kategori', 100);
            $table->enum('status_kategori', ['aktif', 'nonaktif'])->default('aktif');
            $table->primary('id_kategori_produk');
            $table->unique('nama_kategori', 'uq_kategori_produk_nama');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kategori_produk');
    }
};
