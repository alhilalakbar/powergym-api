<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'power_gym_test') {
    exit(2);
}
$base = getenv('MEMBER_CODE_TEST_URL') ?: 'http://powergym-api.test/api/v1';
$login = Http::post($base.'/auth/login', ['username' => 'kasir1', 'password' => getenv('MEMBER_CODE_TEST_PASSWORD') ?: 'powergym-kasir-dev']);
if (! $login->successful()) {
    exit(3);
}
$response = Http::withToken($login->json('data.token'))->post($base.'/members', ['nama_member' => 'Concurrent Member '.bin2hex(random_bytes(3)), 'tanggal_daftar' => '2026-11-07', 'status_member' => 'aktif']);
echo json_encode(['status' => $response->status(), 'code' => $response->json('data.kode_member')]);
