<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paket_membership', function (Blueprint $table): void {
            $table->integer('id_paket_membership')->autoIncrement();
            $table->string('kode_paket_membership', 30);
            $table->string('nama_paket_membership', 100);
            $table->integer('durasi');
            $table->decimal('harga', 12, 2);
            $table->enum('status_paket', ['aktif', 'nonaktif']);
            $table->primary('id_paket_membership');
            $table->unique('kode_paket_membership', 'uq_paket_membership_kode');
        });
        DB::statement('ALTER TABLE `paket_membership` ADD CONSTRAINT `chk_paket_durasi` CHECK (durasi > 0);');
        DB::statement('ALTER TABLE `paket_membership` ADD CONSTRAINT `chk_paket_harga` CHECK (harga >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('paket_membership');
    }
};
