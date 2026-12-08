<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members_checkins', function (Blueprint $table): void {
            $table->integer('id_member_checkins')->autoIncrement();
            $table->integer('id_pengguna');
            $table->integer('id_member');
            $table->integer('id_rfid_cards');
            $table->string('kode_member_checkins', 40);
            $table->dateTime('tanggal_checkin');
            $table->primary('id_member_checkins');
            $table->unique('kode_member_checkins', 'uq_members_checkins_kode');
            $table->index('id_pengguna', 'idx_checkins_pengguna');
            $table->index('id_member', 'idx_checkins_member');
            $table->index('id_rfid_cards', 'idx_checkins_rfid');
            $table->index('tanggal_checkin', 'idx_checkins_tanggal');
            $table->foreign('id_member', 'fk_checkins_member')->references('id_member')->on('members')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_pengguna', 'fk_checkins_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('id_rfid_cards', 'fk_checkins_rfid')->references('id_rfid_cards')->on('rfid_cards')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members_checkins');
    }
};
