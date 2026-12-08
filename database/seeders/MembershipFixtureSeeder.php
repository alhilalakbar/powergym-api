<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MembershipFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $member = DB::table('members')->where('kode_member', 'MBR-0001')->first();
        $package = DB::table('paket_membership')->where('kode_paket_membership', 'BULANAN')->first();
        if ($member === null || $package === null) {
            return;
        }
        foreach ([['2026-09-01', '2026-10-01'], ['2026-10-01', '2026-11-01']] as [$start, $end]) {
            DB::table('membership')->insert([
                'id_member' => $member->id_member,
                'id_paket_membership' => $package->id_paket_membership,
                'harga_paket_snapshot' => $package->harga,
                'durasi_paket_snapshot' => $package->durasi,
                'tanggal_mulai' => $start,
                'tanggal_berakhir' => $end,
                'status_membership' => 'aktif',
            ]);
        }
        DB::table('rfid_cards')->insert([
            'id_member' => $member->id_member,
            'uuid_kartu' => 'SEED-MBR-0001',
            'tanggal_terbit' => '2026-09-01 08:00:00',
            'status_kartu' => 'aktif',
        ]);
    }
}
