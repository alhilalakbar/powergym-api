<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('stok_awal', function (Blueprint $table): void {
            $table->integer('id_stok_awal')->autoIncrement();
            $table->integer('id_pengguna');
            $table->string('kode_stok_awal', 40);
            $table->dateTime('tanggal_pencatatan');
            $table->text('catatan')->nullable();

            $table->enum('status_stok_awal', ['draft', 'posted'])
                ->default('draft');

            $table->primary('id_stok_awal');
            $table->unique('kode_stok_awal', 'uq_stok_awal_kode');
            $table->index('id_pengguna', 'idx_stok_awal_pengguna');
            $table->index('tanggal_pencatatan', 'idx_stok_awal_tanggal');

            $table->foreign('id_pengguna', 'fk_stok_awal_pengguna')
                ->references('id_pengguna')
                ->on('pengguna')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('stok_awal');
    }
};
