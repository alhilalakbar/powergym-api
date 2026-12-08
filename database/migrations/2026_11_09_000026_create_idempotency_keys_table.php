<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->bigIncrements('id_idempotency_key');
            $table->string('key', 120);
            $table->string('endpoint', 120);
            $table->integer('id_pengguna');
            $table->string('request_hash', 64);
            $table->enum('status', ['processing', 'completed']);
            $table->integer('id_pembelian_stok')->nullable();
            $table->timestamps();
            $table->unique(['key', 'endpoint', 'id_pengguna'], 'uq_idempotency_identity');
            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->restrictOnDelete();
            $table->foreign('id_pembelian_stok')->references('id_pembelian_stok')->on('pembelian_stok')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
