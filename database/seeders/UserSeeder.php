<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['username' => 'hillal', 'nama_lengkap' => 'Al Hillal Akbar', 'id_role' => 2, 'email' => 'hilal@powergym.test', 'password' => bcrypt('hilal1234')],
            ['username' => 'azry', 'nama_lengkap' => 'Azry Muhammad Syawal', 'id_role' => 1, 'email' => 'azry@powergym.test', 'password' => bcrypt('azry1234')],
            ['username' => 'bram', 'nama_lengkap' => 'Bernardino Bransman Wangge', 'id_role' => 3, 'email' => 'bram@powergym.test', 'password' => bcrypt('bram1234')],
            ['username' => 'admin1', 'nama_lengkap' => 'Al Hillal Akbar', 'id_role' => 2, 'email' => 'admin1@powergym.test', 'password' => bcrypt('powergym-admin-dev')],
            ['username' => 'owner', 'nama_lengkap' => 'Azry Muhammad Syawal', 'id_role' => 1, 'email' => 'owner@powergym.test', 'password' => bcrypt('powergym-owner-dev')],
            ['username' => 'kasir1', 'nama_lengkap' => 'Bernardino Bransman Wangge', 'id_role' => 3, 'email' => 'kasir1@powergym.test', 'password' => bcrypt('powergym-kasir-dev')],
        ];

        DB::transaction(function () use ($users): void {
            foreach ($users as $user) {
                if (DB::table('role')->where('id_role', $user['id_role'])->doesntExist()) {
                    throw new RuntimeException("User seed dependency missing: role {$user['id_role']} is not available for '{$user['username']}'.");
                }
                $existing = DB::table('pengguna')->where('username', $user['username'])->first();
                if ($existing === null) {
                    DB::table('pengguna')->insert($user);

                    continue;
                }
                if ((int) $existing->id_role !== $user['id_role'] || $existing->nama_lengkap !== $user['nama_lengkap'] || $existing->email !== $user['email']) {
                    throw new RuntimeException("User seed conflict: username '{$user['username']}' already exists with different managed attributes.");
                }
            }
        });
    }
}
