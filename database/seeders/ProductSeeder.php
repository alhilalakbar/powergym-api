<?php

namespace Database\Seeders;

use App\Models\Produk;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {

            $categories = DB::table('kategori_produk')
                ->pluck('id_kategori_produk', 'nama_kategori');

            $categoryMap = [
                'protein' => $categories['Protein & Suplemen'] ?? null,
                'supplement' => $categories['Suplemen'] ?? null,
                'accessory' => $categories['Aksesori & Merchandise'] ?? null,
            ];

            foreach ($categoryMap as $categoryId) {
                if (!$categoryId) {
                    throw new RuntimeException(
                        'Kategori produk belum tersedia. Periksa kategori_produk.'
                    );
                }
            }

            $products = [
                ['protein', 'EVOMASS KOTAK - COKLAT HAZELNUT', 280000],
                ['protein', 'ISOLENE KOTAK - VANILA', 250000],
                ['protein', 'ISOLENE KOTAK - COKLAT', 250000],
                ['protein', 'EVOWHEY KOTAK - COKLAT HAZELNUT', 210000],
                ['protein', 'EVOWHEY KOTAK - COKLAT', 210000],
                ['protein', 'EVOMASS 10 LB - VANILA', 840000],
                ['protein', 'EVOMASS 10 LB - COKLAT', 840000],
                ['protein', 'EVOWHEY 50S - COKLAT', 720000],
                ['protein', 'MASTER WHEY 3 LB - CHOCOMILK', 330000],
                ['protein', 'MASTER WHY 12S - CHOCOMILK', 170000],
                ['protein', 'MASTER WHEY 10 LB - CHOCO AMERITO', 920000],
                ['protein', 'MASTER MASS 12 LB - DARK CHOCO', 640000],
                ['protein', 'NITROTECH WHEY PROTEIN - COKLAT', 1030000],
                ['protein', 'NITROTECH WHEY PROTEIN - STRAWBERRY', 1030000],
                ['protein', 'CARNIVOR SHRED 4 LB - COKLAT', 1230000],
                ['protein', 'BPI ISO HD - COKLAT', 1190000],
                ['protein', 'ON WHEY GS - COFFE', 1150000],
                ['protein', 'MATRIX - COKLAT', 850000],
                ['protein', 'CARNIVOR WHEY 8LB - COKLAT', 1650000],
                ['protein', 'REAL MASS - COKLAT', 950000],
                ['protein', 'ELITE MASS 10LB - COKLAT', 950000],
                ['protein', 'SERIOUS MASS - COKLAT', 1150000],
                ['protein', 'GASPARI PROVEN WHEY - COKLAT', 1200000],
                ['protein', 'DEXTER ISOLATE 5 LBS - COKLAT', 1290000],
                ['protein', 'DEXTER WHEY COKLAT 5 LBS - COKLAT', 990000],
                ['protein', 'DEXTER ANABOLIC RIPPED COFFE 5 LBS - COFFE', 1190000],
                ['protein', 'DEXTER ANABOLIC MES 16 LBS - COKLAT', 1250000],
                ['protein', 'DEXTER ANABOLIC MES 16 LBS - VANILLA', 1250000],
                ['supplement', 'PREVO EVOLENE - GREEN APPLE', 380000],
                ['supplement', 'EVOBOOST', 360000],
                ['supplement', 'BCAA EVOLENE - APEL HIJAU', 330000],
                ['supplement', 'BCAA EVOLENE - MANGO', 330000],
                ['supplement', 'CREVOLENE 30S - ANGGUR', 180000],
                ['supplement', 'CREVOLENE 60S - UNFLAVOUR', 290000],
                ['supplement', 'MASTER CREATINE - ANGGUR', 190000],
                ['supplement', 'M1 PRO CREATINE - TROPICAL', 250000],
                ['supplement', 'M1 PRO CREATINE - GREEN APPLE', 250000],
                ['supplement', 'M1 PRO CREATINE - BUBBLEGUM', 250000],
                ['supplement', 'M1 PRO CREATINE - MIXBERRY', 250000],
                ['supplement', 'M1 PRO CREATINE - GUAVA', 250000],
                ['supplement', 'NITROTECH RIPPED - COKLAT', 1230000],
                ['supplement', 'XTEND BCAA 90S - BLUEBERRY', 1020000],
                ['supplement', 'ALPHAFIBBER - ORANGE', 270000],
                ['supplement', 'MUTANT AMINO - 300 TAB', 420000],
                ['supplement', 'HOTTO 16 S - UBI UNGU', 310000],
                ['supplement', 'FLIMTY 16 S - RASBERRY', 260000],
                ['supplement', 'FLIMTY 16 S - BLACKCURRENT', 260000],
                ['supplement', 'DEXTER TURBO GREN APPLE 4SS', 549000],
                ['supplement', 'DEXTER CLA BLUBERRY 50S', 549000],
                ['accessory', 'SARUNG TANGAN PROFESIONAL - M', 150000],
                ['accessory', 'BELT GYM - S', 180000],
                ['accessory', 'BELT GYM - M', 180000],
                ['accessory', 'BELT GYM - L', 180000],
                ['accessory', 'BELT GYM - XL', 180000],
            ];

            foreach ([
                ['PRD-001', 'Protein Baseline'],
                ['PRD-020', 'Supplement Baseline'],
            ] as [$code, $name]) {
                Produk::firstOrCreate(
                    ['kode_produk' => $code],
                    ['id_kategori_produk' => $categoryMap['protein'], 'nama_produk' => $name, 'harga' => 1000, 'stok' => 0, 'stok_minimum' => 0, 'status_produk' => 'aktif'],
                );
            }

            foreach ($products as $index => [$category, $name, $price]) {

                $code = 'PRD-' . str_pad(
                    (string) ($index + 1),
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                Produk::firstOrCreate(
                    ['kode_produk' => $code],
                    [
                        'id_kategori_produk' => $categoryMap[$category],
                        'nama_produk' => $name,
                        'harga' => $price,
                        'stok' => 0,
                        'stok_minimum' => 0,
                        'status_produk' => 'aktif',
                    ]
                );
            }


            $maxProductNumber = DB::table('produk')
                ->where('kode_produk', 'like', 'PRD-%')
                ->selectRaw(
                    'MAX(CAST(SUBSTRING(kode_produk, 5) AS UNSIGNED)) AS max_number'
                )
                ->value('max_number');

            $counterDate = now('Asia/Jakarta')->toDateString();

            $existingCounter = DB::table('counter_kode')
                ->where('jenis_kode', 'PRD')
                ->where('tanggal_kode', $counterDate)
                ->value('nilai_terakhir');

            $lastNumber = max(
                (int) $maxProductNumber,
                (int) $existingCounter
            );

            DB::table('counter_kode')->updateOrInsert(
                [
                    'jenis_kode' => 'PRD',
                    'tanggal_kode' => $counterDate,
                ],
                [
                    'nilai_terakhir' => $lastNumber,
                ]
            );
        });
    }
}
