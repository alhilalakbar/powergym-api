<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fcm_device_tokens', function (Blueprint $table): void {
            $table->id('id_fcm_device_token');
            $table->integer('id_pengguna');
            $table->string('token', 512)->unique();
            $table->string('platform', 20)->default('android');
            $table->string('device_id', 255)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
            $table->index(['id_pengguna', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fcm_device_tokens');
    }
};
