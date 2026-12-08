<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfid_cards', function (Blueprint $table): void {
            $table->integer('id_rfid_cards')->autoIncrement();
            $table->integer('id_member');
            $table->string('uuid_kartu', 100);
            $table->dateTime('tanggal_terbit');
            $table->enum('status_kartu', ['aktif', 'nonaktif']);
            $table->dateTime('tanggal_dinonaktifkan')->nullable();
            $table->string('alasan_nonaktif', 255)->nullable();
            $table->primary('id_rfid_cards');
            $table->unique('uuid_kartu', 'uq_rfid_uuid_kartu');
            $table->index('id_member', 'idx_rfid_member');
            $table->foreign('id_member', 'fk_rfid_member')->references('id_member')->on('members')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfid_cards');
    }
};
