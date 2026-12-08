<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MemberSeeder extends Seeder
{
    public function run(): void
    {
        $members = [
            [
                'kode_member' => 'MBR-0001',
                'nama_member' => 'Samuel Gabe Hutapea',
            ],
            [
                'kode_member' => 'MBR-001',
                'nama_member' => 'Samuel Gabe Hutapea',
            ],
            [
                'kode_member' => 'MBR-002',
                'nama_member' => 'Daniel Andreas Simbolon',
            ],
            [
                'kode_member' => 'MBR-003',
                'nama_member' => 'Jonathan Maruli Siregar',
            ],
            [
                'kode_member' => 'MBR-004',
                'nama_member' => 'Michael Fernando Situmorang',
            ],
            [
                'kode_member' => 'MBR-005',
                'nama_member' => 'David Natanael Tampubolon',
            ],
            [
                'kode_member' => 'MBR-006',
                'nama_member' => 'Andreas Samuel Hutagalung',
            ],
            [
                'kode_member' => 'MBR-007',
                'nama_member' => 'Rafael Bonar Simanjuntak',
            ],
            [
                'kode_member' => 'MBR-008',
                'nama_member' => 'Gabriel Tua Panjaitan',
            ],
            [
                'kode_member' => 'MBR-009',
                'nama_member' => 'Stefanus Roy Manurung',
            ],
            [
                'kode_member' => 'MBR-010',
                'nama_member' => 'Adrian Christian Nainggolan',
            ],

            [
                'kode_member' => 'MBR-011',
                'nama_member' => 'Samuel Aditya Pratama',
            ],
            [
                'kode_member' => 'MBR-012',
                'nama_member' => 'Daniel Bagas Saputra',
            ],
            [
                'kode_member' => 'MBR-013',
                'nama_member' => 'Gabriel Dimas Wicaksono',
            ],
            [
                'kode_member' => 'MBR-014',
                'nama_member' => 'Andreas Jatmiko Nugroho',
            ],
            [
                'kode_member' => 'MBR-015',
                'nama_member' => 'Michael Arya Pamungkas',
            ],
            [
                'kode_member' => 'MBR-016',
                'nama_member' => 'Jonathan Bayu Prakoso',
            ],
            [
                'kode_member' => 'MBR-017',
                'nama_member' => 'David Bima Kurniawan',
            ],
            [
                'kode_member' => 'MBR-018',
                'nama_member' => 'Rafael Danang Setiawan',
            ],
            [
                'kode_member' => 'MBR-019',
                'nama_member' => 'Emanuel Jaya Kusuma',
            ],
            [
                'kode_member' => 'MBR-020',
                'nama_member' => 'Stefanus Wahyu Hidayat',
            ],

            [
                'kode_member' => 'MBR-021',
                'nama_member' => 'Ethan Brooks',
            ],
            [
                'kode_member' => 'MBR-022',
                'nama_member' => 'Michael Anderson',
            ],
            [
                'kode_member' => 'MBR-023',
                'nama_member' => 'Jacob Williams',
            ],
            [
                'kode_member' => 'MBR-024',
                'nama_member' => 'Daniel Carter',
            ],
            [
                'kode_member' => 'MBR-025',
                'nama_member' => 'Gabriel Martinez',
            ],
            [
                'kode_member' => 'MBR-026',
                'nama_member' => 'Alejandro Rivera',
            ],
            [
                'kode_member' => 'MBR-027',
                'nama_member' => 'Mateo Hernandez',
            ],
            [
                'kode_member' => 'MBR-028',
                'nama_member' => 'Sebastian Garcia',
            ],
            [
                'kode_member' => 'MBR-029',
                'nama_member' => 'Lucas Rodriguez',
            ],
            [
                'kode_member' => 'MBR-030',
                'nama_member' => 'Adrian Morales',
            ],
        ];

        DB::transaction(function () use ($members): void {
            foreach ($members as $member) {
                $data = [
                    ...$member,
                    'tanggal_daftar' => now()->toDateString(),
                    'status_member' => 'aktif',
                ];

                $existing = DB::table('members')
                    ->where('kode_member', $data['kode_member'])
                    ->first();

                if ($existing === null) {
                    DB::table('members')->insert($data);

                    continue;
                }

                $matches = $existing->nama_member === $data['nama_member']
                    && $existing->status_member === $data['status_member'];

                if (! $matches) {
                    throw new RuntimeException(
                        "Member seed conflict: kode '{$data['kode_member']}' sudah digunakan dengan atribut berbeda."
                    );
                }
            }
        });
    }
}
