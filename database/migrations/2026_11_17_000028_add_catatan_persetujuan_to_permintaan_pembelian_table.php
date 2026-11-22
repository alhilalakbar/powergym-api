<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('permintaan_pembelian', function (Blueprint $table): void {
            $table->text('catatan_persetujuan')->nullable()->after('catatan');
        });
    }

    public function down(): void
    {
        Schema::table('permintaan_pembelian', function (Blueprint $table): void {
            $table->dropColumn('catatan_persetujuan');
        });
    }
};
