<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_produk', function (Blueprint $table): void {
            $table->integer('id_supplier_produk')->autoIncrement();
            $table->string('kode_supplier_produk', 40);
            $table->string('nama_supplier', 150);
            $table->string('nomor_telepon', 30)->nullable();
            $table->text('alamat_supplier')->nullable();
            $table->enum('status_supplier', ['aktif', 'nonaktif']);
            $table->primary('id_supplier_produk');
            $table->unique('kode_supplier_produk', 'uq_supplier_kode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_produk');
    }
};
