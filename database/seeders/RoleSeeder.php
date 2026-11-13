<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            1 => 'Owner',
            2 => 'Admin',
            3 => 'Kasir',
        ];

        DB::transaction(function () use ($roles): void {
            foreach ($roles as $id => $name) {
                $byId = DB::table('role')->where('id_role', $id)->first();
                $byName = DB::table('role')->where('nama_role', $name)->first();

                if ($byId !== null && $byId->nama_role !== $name) {
                    throw new RuntimeException(
                        "Role conflict: id_role {$id} is already assigned to '{$byId->nama_role}', expected '{$name}'.",
                    );
                }

                if ($byName !== null && (int) $byName->id_role !== $id) {
                    throw new RuntimeException(
                        "Role conflict: '{$name}' is already assigned to id_role {$byName->id_role}, expected {$id}.",
                    );
                }

                if ($byId === null && $byName === null) {
                    DB::table('role')->insert([
                        'id_role' => $id,
                        'nama_role' => $name,
                    ]);
                }
            }
        });
    }
}
