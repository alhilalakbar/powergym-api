<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengguna', function (Blueprint $table): void {
            $table->integer('id_pengguna')->autoIncrement();
            $table->integer('id_role');
            $table->string('username', 50);
            $table->string('password', 255);
            $table->string('nama_lengkap', 100);
            $table->string('email', 100)->nullable();
            $table->primary('id_pengguna');
            $table->unique('username', 'uq_pengguna_username');
            $table->unique('email', 'uq_pengguna_email');
            $table->index('id_role', 'idx_pengguna_id_role');
            $table->foreign('id_role', 'fk_pengguna_role')->references('id_role')->on('role')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengguna');
    }
};
