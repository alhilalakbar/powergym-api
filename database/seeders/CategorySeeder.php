<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Protein & Suplemen', 'Suplemen', 'Aksesori & Merchandise'] as $name) {
            $existing = DB::table('kategori_produk')
                ->where('nama_kategori', $name)
                ->first();

            if ($existing === null) {
                DB::table('kategori_produk')->insert([
                    'nama_kategori' => $name,
                    'status_kategori' => 'aktif',
                ]);

                continue;
            }

            if ($existing->status_kategori !== 'aktif') {
                throw new RuntimeException(
                    "Category seed conflict: '{$name}' exists with status '{$existing->status_kategori}', expected 'aktif'.",
                );
            }
        }
    }
}
