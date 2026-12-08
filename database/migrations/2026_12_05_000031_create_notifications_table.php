<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id('id_notification');
            $table->integer('id_pengguna');
            $table->string('type', 80);
            $table->string('event_key', 191);
            $table->string('title', 255);
            $table->text('message');
            $table->string('entity_type', 80);
            $table->integer('entity_id');
            $table->string('product_name', 150);
            $table->integer('stock_actual');
            $table->integer('stock_minimum');
            $table->integer('stock_shortage')->default(0);
            $table->string('status', 40)->default('Perlu restock');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
            $table->foreign('entity_id')->references('id_produk')->on('produk')->restrictOnDelete();
            $table->unique(['id_pengguna', 'event_key']);
            $table->index(['id_pengguna', 'read_at', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
