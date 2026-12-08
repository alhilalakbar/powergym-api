<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_stock_alert_states', function (Blueprint $table): void {
            $table->id('id_product_stock_alert_state');
            $table->integer('id_produk')->unique();
            $table->boolean('is_low_stock')->default(false);
            $table->timestamp('entered_low_stock_at')->nullable();
            $table->timestamp('recovered_at')->nullable();
            $table->integer('stock_snapshot')->default(0);
            $table->integer('minimum_stock_snapshot')->default(0);
            $table->timestamps();
            $table->foreign('id_produk')->references('id_produk')->on('produk')->cascadeOnDelete();
            $table->index(['is_low_stock', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stock_alert_states');
    }
};
