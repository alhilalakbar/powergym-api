<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table): void {
            $table->integer('id_member')->autoIncrement();
            $table->string('kode_member', 30);
            $table->string('nama_member', 100);
            $table->date('tanggal_daftar');
            $table->enum('status_member', ['aktif', 'nonaktif']);
            $table->primary('id_member');
            $table->unique('kode_member', 'uq_members_kode_member');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
