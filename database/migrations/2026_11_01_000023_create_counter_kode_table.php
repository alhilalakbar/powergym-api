<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counter_kode', function (Blueprint $table): void {
            $table->integer('id_counter_kode')->autoIncrement();
            $table->string('jenis_kode', 30);
            $table->date('tanggal_kode');
            $table->integer('nilai_terakhir')->default(0);
            $table->primary('id_counter_kode');
            $table->unique(['jenis_kode', 'tanggal_kode'], 'uq_counter_jenis_tanggal');
        });
        DB::statement('ALTER TABLE `counter_kode` ADD CONSTRAINT `chk_counter_nilai` CHECK (nilai_terakhir >= 0);');
    }

    public function down(): void
    {
        Schema::dropIfExists('counter_kode');
    }
};
