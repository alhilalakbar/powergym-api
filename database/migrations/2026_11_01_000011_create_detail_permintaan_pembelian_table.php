<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('detail_permintaan_pembelian', function (Blueprint $table): void {
            $table->integer('id_detail_permintaan')->autoIncrement();
            $table->integer('id_permintaan');
            $table->integer('id_produk');
            $table->integer('jumlah_diminta');
            $table->integer('jumlah_disetujui')->nullable();
            $table->text('catatan')->nullable();

            $table->primary('id_detail_permintaan');

            $table->index('id_permintaan', 'idx_detail_permintaan_header');
            $table->index('id_produk', 'idx_detail_permintaan_produk');
            $table->unique(['id_permintaan', 'id_produk'], 'uq_detail_permintaan_produk');

            $table->foreign('id_permintaan', 'fk_detail_permintaan_header')
                ->references('id_permintaan')
                ->on('permintaan_pembelian')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('id_produk', 'fk_detail_permintaan_produk')
                ->references('id_produk')
                ->on('produk')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        DB::statement("
            ALTER TABLE `detail_permintaan_pembelian`
            ADD CONSTRAINT `chk_detail_permintaan_jumlah`
            CHECK (`jumlah_diminta` > 0);
        ");

        DB::statement("
            ALTER TABLE `detail_permintaan_pembelian`
            ADD CONSTRAINT `chk_detail_permintaan_disetujui`
            CHECK (
                `jumlah_disetujui` IS NULL
                OR (
                    `jumlah_disetujui` >= 0
                    AND `jumlah_disetujui` <= `jumlah_diminta`
                )
            );
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_permintaan_pembelian');
    }
};
