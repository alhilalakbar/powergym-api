<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MembershipPackageSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('paket_membership')->insert([
            'kode_paket_membership' => 'BULANAN',
            'nama_paket_membership' => 'Paket Bulanan',
            'durasi' => 1,
            'harga' => 150000,
            'status_paket' => 'aktif',
        ]);
    }
}
