<?php

/**
 * Real HTTP concurrency harness. Run only against the configured test database.
 * It deliberately uses curl_multi instead of Laravel's in-process test client.
 */

use App\Models\Member;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Pengguna;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.database') !== 'power_gym_test') {
    fwrite(STDERR, "Refusing to run: configured database is not power_gym_test.\n");
    exit(2);
}

$baseUrl = getenv('CONCURRENCY_TEST_URL') ?: 'http://127.0.0.1:8099/api/v1';
$password = getenv('CONCURRENCY_TEST_PASSWORD') ?: 'powergym-kasir-dev';
$run = bin2hex(random_bytes(5));
$member = Member::create(['kode_member' => $run, 'nama_member' => 'HTTP concurrency fixture', 'tanggal_daftar' => now()->toDateString(), 'status_member' => 'aktif']);
$package = PaketMembership::where('status_paket', 'aktif')->orderBy('id_paket_membership')->firstOrFail();
$createdMembershipIds = [];
$createdPaymentIds = [];
$proofFiles = [];

function request(string $url, string $token, array $body = [], ?string $file = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Authorization: Bearer '.$token];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 30]);
    if ($file !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['bukti_pembayaran' => new CURLFile($file, 'image/png', 'proof.png')]);
    } else {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }
    $bodyText = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    return ['status' => $status, 'json' => json_decode($bodyText ?: '', true), 'error' => $error];
}

function parallelRequests(array $requests): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $key => $request) {
        $ch = curl_init($request['url']);
        $headers = ['Accept: application/json', 'Authorization: Bearer '.$request['token']];
        $options = [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 60];
        if (isset($request['file'])) {
            $options[CURLOPT_POSTFIELDS] = ['bukti_pembayaran' => new CURLFile($request['file'], 'image/png', 'proof.png')];
        } else {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_HTTPHEADER] = $headers;
            $options[CURLOPT_POSTFIELDS] = json_encode($request['body'] ?? [], JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($ch, $options);
        curl_multi_add_handle($multi, $ch);
        $handles[$key] = $ch;
    }
    do {
        $running = 0;
        curl_multi_exec($multi, $running);
        if ($running > 0) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running > 0);
    $results = [];
    foreach ($handles as $key => $ch) {
        $text = curl_multi_getcontent($ch);
        $results[$key] = ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'json' => json_decode($text ?: '', true), 'error' => curl_error($ch)];
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
    }
    curl_multi_close($multi);

    return $results;
}

function outputScenario(string $name, array $results): void
{
    $statuses = array_count_values(array_map(static fn (array $result): int => $result['status'], $results));
    echo $name.': '.json_encode($statuses, JSON_THROW_ON_ERROR).' (parallel requests: '.count($results).")\n";
}

try {
    $login = request($baseUrl.'/auth/login', '', ['username' => 'kasir1', 'password' => $password]);
    if ($login['status'] !== 200 || ! isset($login['json']['data']['token'])) {
        throw new RuntimeException('HTTP login failed.');
    }
    $token = $login['json']['data']['token'];

    // A: 10 independent memberships focus solely on counter allocation.
    $membershipIds = [];
    for ($i = 0; $i < 10; $i++) {
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $membershipIds[] = $membership->id_membership;
        $createdMembershipIds[] = $membership->id_membership;
    }
    $counterBefore = (int) DB::table('counter_kode')->where('jenis_kode', 'PAY')->whereDate('tanggal_kode', now('Asia/Jakarta')->toDateString())->value('nilai_terakhir');
    $requests = [];
    foreach ($membershipIds as $id) {
        $requests[] = ['url' => $baseUrl.'/payments', 'token' => $token, 'body' => ['id_membership' => $id, 'metode_pembayaran' => 'tunai']];
    }
    $results = parallelRequests($requests);
    outputScenario('A counter / independent payments', $results);
    $successful = array_values(array_filter($results, static fn (array $result): bool => $result['status'] === 201));
    foreach ($successful as $result) {
        $createdPaymentIds[] = $result['json']['data']['id_pembayaran_membership'];
    }
    $codes = array_map(static fn (array $result): string => $result['json']['data']['kode_pembayaran_membership'], $successful);
    if (count($successful) !== 10 || count(array_unique($codes)) !== 10 || (int) DB::table('counter_kode')->where('jenis_kode', 'PAY')->whereDate('tanggal_kode', now('Asia/Jakarta')->toDateString())->value('nilai_terakhir') !== $counterBefore + 10) {
        throw new RuntimeException('Scenario A database invariant failed.');
    }
    if (count(PembayaranMembership::whereIn('id_pembayaran_membership', $createdPaymentIds)->get()) !== 10) {
        throw new RuntimeException('Scenario A payment count failed.');
    }

    // B: 10 requests for the same membership; exactly one can pass the row lock.
    $same = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
    $createdMembershipIds[] = $same->id_membership;
    $requests = array_fill(0, 10, ['url' => $baseUrl.'/payments', 'token' => $token, 'body' => ['id_membership' => $same->id_membership, 'metode_pembayaran' => 'tunai']]);
    $results = parallelRequests($requests);
    outputScenario('B same membership payment', $results);
    $successful = array_values(array_filter($results, static fn (array $result): bool => $result['status'] === 201));
    foreach ($successful as $result) {
        $createdPaymentIds[] = $result['json']['data']['id_pembayaran_membership'];
    }
    if (count($successful) !== 1 || PembayaranMembership::where('id_membership', $same->id_membership)->count() !== 1) {
        throw new RuntimeException('Scenario B database invariant failed.');
    }

    // C/D: repeated real HTTP races for confirm/cancel and confirm/confirm.
    for ($round = 0; $round < 3; $round++) {
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $createdMembershipIds[] = $membership->id_membership;
        $payment = PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'kode_pembayaran_membership' => 'R-'.$run.'-'.$round, 'tanggal_pembayaran' => now(), 'jumlah_pembayaran' => $package->harga, 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'pending']);
        $createdPaymentIds[] = $payment->id_pembayaran_membership;
        $results = parallelRequests([['url' => $baseUrl.'/payments/'.$payment->id_pembayaran_membership.'/confirm', 'token' => $token], ['url' => $baseUrl.'/payments/'.$payment->id_pembayaran_membership.'/cancel', 'token' => $token]]);
        outputScenario('C confirm vs cancel round '.($round + 1), $results);
        $ok = count(array_filter($results, static fn (array $result): bool => $result['status'] === 200));
        $payment->refresh();
        $membership->refresh();
        if ($ok !== 1 || ! in_array($payment->status_pembayaran, ['berhasil', 'dibatalkan'], true) || ($payment->status_pembayaran === 'berhasil') !== ($membership->status_membership === 'aktif')) {
            throw new RuntimeException('Scenario C database invariant failed.');
        }

        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $createdMembershipIds[] = $membership->id_membership;
        $payment = PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'kode_pembayaran_membership' => 'RC-'.$run.'-'.$round, 'tanggal_pembayaran' => now(), 'jumlah_pembayaran' => $package->harga, 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'pending']);
        $createdPaymentIds[] = $payment->id_pembayaran_membership;
        $results = parallelRequests(array_fill(0, 2, ['url' => $baseUrl.'/payments/'.$payment->id_pembayaran_membership.'/confirm', 'token' => $token]));
        outputScenario('D confirm vs confirm round '.($round + 1), $results);
        $ok = count(array_filter($results, static fn (array $result): bool => $result['status'] === 200));
        $payment->refresh();
        $membership->refresh();
        if ($ok !== 1 || $payment->status_pembayaran !== 'berhasil' || $membership->status_membership !== 'aktif') {
            throw new RuntimeException('Scenario D database invariant failed.');
        }
    }

    // E: upload and confirm are intentionally raced; either lock order is valid.
    $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
    $createdMembershipIds[] = $membership->id_membership;
    $payment = PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'kode_pembayaran_membership' => 'RP-'.$run, 'tanggal_pembayaran' => now(), 'jumlah_pembayaran' => $package->harga, 'metode_pembayaran' => 'qris', 'status_pembayaran' => 'pending']);
    $createdPaymentIds[] = $payment->id_pembayaran_membership;
    $proof = tempnam(sys_get_temp_dir(), 'qris-');
    file_put_contents($proof, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    $proofFiles[] = $proof;
    $results = parallelRequests([['url' => $baseUrl.'/payments/'.$payment->id_pembayaran_membership.'/proof', 'token' => $token, 'file' => $proof], ['url' => $baseUrl.'/payments/'.$payment->id_pembayaran_membership.'/confirm', 'token' => $token]]);
    outputScenario('E proof vs confirm', $results);
    $payment->refresh();
    $membership->refresh();
    if ($payment->status_pembayaran === 'berhasil' && ! $payment->bukti_pembayaran) {
        throw new RuntimeException('Scenario E succeeded without proof reference.');
    }
    if ($payment->bukti_pembayaran && ! is_file(storage_path('app/private/'.$payment->bukti_pembayaran))) {
        throw new RuntimeException('Scenario E proof reference has no file.');
    }
    echo "All HTTP concurrency database invariants passed.\n";
} finally {
    foreach ($proofFiles as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if ($createdPaymentIds) {
        DB::table('pembayaran_membership')->whereIn('id_pembayaran_membership', $createdPaymentIds)->delete();
    }
    if ($createdMembershipIds) {
        DB::table('membership')->whereIn('id_membership', $createdMembershipIds)->delete();
    }
    $member->delete();
}
