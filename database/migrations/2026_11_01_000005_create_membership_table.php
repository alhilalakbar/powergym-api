<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership', function (Blueprint $table): void {
            $table->integer('id_membership')->autoIncrement();
            $table->integer('id_member');
            $table->integer('id_paket_membership');
            $table->decimal('harga_paket_snapshot', 12, 2);
            $table->integer('durasi_paket_snapshot');
            $table->date('tanggal_mulai');
            $table->date('tanggal_berakhir');
            $table->enum('status_membership', ['pending', 'aktif', 'kedaluwarsa']);
            $table->primary('id_membership');
            $table->index('id_member', 'idx_membership_id_member');
            $table->index('id_paket_membership', 'idx_membership_id_paket');
            $table->index(['tanggal_mulai', 'tanggal_berakhir'], 'idx_membership_periode');
            $table->foreign('id_member', 'fk_membership_member')->references('id_member')->on('members')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_paket_membership', 'fk_membership_paket')->references('id_paket_membership')->on('paket_membership')->cascadeOnUpdate()->restrictOnDelete();
        });
        DB::statement('ALTER TABLE `membership` ADD CONSTRAINT `chk_membership_periode` CHECK (tanggal_berakhir >= tanggal_mulai);');
    }

    public function down(): void
    {
        Schema::dropIfExists('membership');
    }
};
