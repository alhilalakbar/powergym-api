<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SupplierSeeder extends Seeder
{
    public function run(): void
    {
        $suppliers = [
            [
                'kode_supplier_produk' => 'SUP-001',
                'nama_supplier' => 'Perfection Fitness Supplement Shop',
                'nomor_telepon' => '081908866623',
                'alamat_supplier' => 'Mangga Dua Square, Jl. Gunung Sahari No. 1, Lantai 3, Blok A/117, Ancol, Pademangan, Jakarta Utara',
                'status_supplier' => 'aktif',
            ],
            [
                'kode_supplier_produk' => 'SUP-002',
                'nama_supplier' => 'Muscle First Jakarta Utara',
                'nomor_telepon' => '0895414638927',
                'alamat_supplier' => 'Jl. V Teluk Gong No. 114, Pejagalan, Penjaringan, Jakarta Utara',
                'status_supplier' => 'aktif',
            ],
            [
                'kode_supplier_produk' => 'SUP-003',
                'nama_supplier' => 'SusuFitnessku Citra Garden',
                'nomor_telepon' => '0878-2379-6367',
                'alamat_supplier' => 'Jl. Citra Garden City 6 No. 11 Ruko, RT.4/RW.15, Tegal Alur, Kalideres, Kota Jakarta Barat, DKI Jakarta 11820',
                'status_supplier' => 'aktif',
            ],
            [
                'kode_supplier_produk' => 'SUP-004',
                'nama_supplier' => 'Muscle First | M1 Nutrition',
                'nomor_telepon' => '0812-8949-7391',
                'alamat_supplier' => 'Ruko Mutiara Taman Palem D1 No. 36-37, RT.4/RW.14, Cengkareng Timur, Kecamatan Cengkareng, Kota Jakarta Barat, DKI Jakarta 11730',
                'status_supplier' => 'aktif',
            ],
            [
                'kode_supplier_produk' => 'SUP-005',
                'nama_supplier' => 'Zazz Sport',
                'nomor_telepon' => '0852-1157-7829',
                'alamat_supplier' => 'Pusat Grosir Metro Tanah Abang (PGMTA), Lantai 2, Blok C No. 2, Tanah Abang, Jakarta Pusat',
                'status_supplier' => 'aktif',
            ],
        ];

        DB::transaction(function () use ($suppliers): void {
            foreach ($suppliers as $supplier) {
                $existing = DB::table('supplier_produk')
                    ->where('kode_supplier_produk', $supplier['kode_supplier_produk'])
                    ->first();

                if ($existing === null) {
                    DB::table('supplier_produk')->insert($supplier);

                    continue;
                }

                $matches = $existing->nama_supplier === $supplier['nama_supplier']
                    && $existing->nomor_telepon === $supplier['nomor_telepon']
                    && $existing->alamat_supplier === $supplier['alamat_supplier']
                    && $existing->status_supplier === $supplier['status_supplier'];

                if (! $matches) {
                    throw new RuntimeException(
                        "Supplier seed conflict: kode '{$supplier['kode_supplier_produk']}' sudah digunakan dengan atribut berbeda."
                    );
                }
            }
        });
    }
}
