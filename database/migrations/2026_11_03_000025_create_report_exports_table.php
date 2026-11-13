<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table): void {
            $table->integer('id_report_export')->autoIncrement();
            $table->integer('id_pengguna');
            $table->enum('format', ['pdf', 'xlsx']);
            $table->json('periode');
            $table->json('kategori');
            $table->json('bagian_laporan');
            $table->timestamp('created_at')->useCurrent();
            $table->primary('id_report_export');
            $table->index('id_pengguna', 'idx_report_exports_pengguna');
            $table->index('created_at', 'idx_report_exports_created_at');
            $table->foreign('id_pengguna', 'fk_report_exports_pengguna')
                ->references('id_pengguna')
                ->on('pengguna')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
