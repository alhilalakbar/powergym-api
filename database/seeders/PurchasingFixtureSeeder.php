<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PurchasingFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $admin = DB::table('pengguna')->where('username', 'admin1')->value('id_pengguna');
        $product = DB::table('produk')->where('kode_produk', 'PRD-001')->value('id_produk');
        $supplier = DB::table('supplier_produk')->value('id_supplier_produk');
        if (! $admin || ! $product || ! $supplier) {
            return;
        }
        $request = DB::table('permintaan_pembelian')->insertGetId([
            'id_pengaju' => $admin,
            'kode_permintaan' => 'PRQ-0001',
            'tanggal_permintaan' => '2026-11-01 08:00:00',
            'status_permintaan' => 'pending',
        ], 'id_permintaan');
        DB::table('detail_permintaan_pembelian')->insert([
            'id_permintaan' => $request,
            'id_produk' => $product,
            'jumlah_diminta' => 1,
            'jumlah_disetujui' => null,
        ]);
    }
}
