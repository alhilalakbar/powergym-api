<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MembershipPackageSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('paket_membership')->insert([
            [
                'kode_paket_membership' => 'PKT-0001',
                'nama_paket_membership' => 'Power Spark',
                'durasi' => 1,
                'harga' => 65000,
                'status_paket' => 'aktif',
            ],
            [
                'kode_paket_membership' => 'PKT-0002',
                'nama_paket_membership' => 'Power Build',
                'durasi' => 3,
                'harga' => 180000,
                'status_paket' => 'aktif',
            ],
            [
                'kode_paket_membership' => 'PKT-0003',
                'nama_paket_membership' => 'Power Surge',
                'durasi' => 6,
                'harga' => 330000,
                'status_paket' => 'aktif',
            ],
            [
                'kode_paket_membership' => 'PKT-0004',
                'nama_paket_membership' => 'Power Mastery',
                'durasi' => 12,
                'harga' => 600000,
                'status_paket' => 'aktif',
            ],
        ]);
    }
}
