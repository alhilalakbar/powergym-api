<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role', function (Blueprint $table): void {
            $table->integer('id_role')->autoIncrement();
            $table->string('nama_role', 50);
            $table->primary('id_role');
            $table->unique('nama_role', 'uq_role_nama_role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role');
    }
};
