<?php

/**
 * Process-level HTTP hardening harness for Task 9.2.
 * Run only against an already running local API backed by power_gym_test.
 */

use App\Models\Member;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Pengguna;
use App\Models\RfidCard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (config('database.connections.mysql.database') !== 'power_gym_test') {
    fwrite(STDERR, "Refusing to run: configured database is not power_gym_test.\n");
    exit(2);
}

$baseUrl = rtrim(getenv('CONCURRENCY_TEST_URL') ?: 'http://127.0.0.1:8099/api/v1', '/');
$password = getenv('CONCURRENCY_TEST_PASSWORD') ?: 'powergym-kasir-dev';
$workers = (int) (getenv('CONCURRENCY_SERVER_WORKERS') ?: 0);
if ($workers < 2) {
    fwrite(STDERR, "Refusing to run genuine concurrency verification without at least 2 server workers. Set CONCURRENCY_SERVER_WORKERS.\n");
    exit(3);
}
$run = 'CONC-'.$baseUrl.'-'.bin2hex(random_bytes(5));
$run = substr(preg_replace('/[^A-Za-z0-9-]/', '-', $run), 0, 25);
$createdMembers = [];
$createdMemberships = [];
$createdPayments = [];
$createdCards = [];

function httpRequest(string $url, string $token, array $body = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$token, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR),
    ]);
    $text = curl_exec($ch);
    $result = ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'json' => json_decode($text ?: '', true), 'error' => curl_error($ch)];
    curl_close($ch);

    return $result;
}

function parallelRequests(array $requests): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $key => $request) {
        $ch = curl_init($request['url']);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$request['token'], 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($request['body'], JSON_THROW_ON_ERROR)]);
        curl_multi_add_handle($multi, $ch);
        $handles[$key] = $ch;
    }
    do {
        $running = 0;
        curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running);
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

function statuses(array $results): string
{
    return json_encode(array_count_values(array_map(static fn (array $result): int => $result['status'], $results)), JSON_THROW_ON_ERROR);
}

function fixture(string $code, bool $eligible, array &$members, array &$memberships, array &$payments, array &$cards): array
{
    $member = Member::create(['kode_member' => $code, 'nama_member' => 'Concurrency fixture', 'tanggal_daftar' => now('Asia/Jakarta')->toDateString(), 'status_member' => 'aktif']);
    $members[] = $member->id_member;
    $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => $code.'-OLD', 'tanggal_terbit' => now('Asia/Jakarta'), 'status_kartu' => 'aktif']);
    $cards[] = $card->id_rfid_cards;
    if ($eligible) {
        $package = PaketMembership::where('status_paket', 'aktif')->orderBy('id_paket_membership')->firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now('Asia/Jakarta')->subDay()->toDateString(), 'tanggal_berakhir' => now('Asia/Jakarta')->addMonth()->toDateString(), 'status_membership' => 'aktif']);
        $memberships[] = $membership->id_membership;
        $payment = PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'kode_pembayaran_membership' => $code.'-PAY', 'tanggal_pembayaran' => now('Asia/Jakarta'), 'jumlah_pembayaran' => 1, 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'berhasil']);
        $payments[] = $payment->id_pembayaran_membership;
    }

    return [$member, $card];
}

try {
    echo 'Configured HTTP workers: '.$workers.PHP_EOL;
    $login = httpRequest($baseUrl.'/auth/login', '', ['username' => 'kasir1', 'password' => $password]);
    if ($login['status'] !== 200 || ! isset($login['json']['data']['token'])) {
        throw new RuntimeException('HTTP login failed.');
    }
    $token = $login['json']['data']['token'];

    [$replacementMember, $replacementCard] = fixture($run.'-REP', false, $createdMembers, $createdMemberships, $createdPayments, $createdCards);
    $replacementResults = parallelRequests([
        ['url' => $baseUrl.'/members/'.$replacementMember->id_member.'/rfid-cards', 'token' => $token, 'body' => ['uuid_kartu' => $run.'-REP-A']],
        ['url' => $baseUrl.'/members/'.$replacementMember->id_member.'/rfid-cards', 'token' => $token, 'body' => ['uuid_kartu' => $run.'-REP-B']],
    ]);
    echo 'A concurrent replacement: '.statuses($replacementResults).PHP_EOL;
    $active = RfidCard::where('id_member', $replacementMember->id_member)->where('status_kartu', 'aktif')->count();
    $oldInactive = $replacementCard->fresh()->status_kartu === 'nonaktif';
    if ($active !== 1 || ! $oldInactive) {
        throw new RuntimeException('Replacement invariant failed.');
    }

    [$sameMember, $sameCard] = fixture($run.'-SAME', true, $createdMembers, $createdMemberships, $createdPayments, $createdCards);
    $sameResults = parallelRequests(array_fill(0, 2, ['url' => $baseUrl.'/member-checkins', 'token' => $token, 'body' => ['uuid_kartu' => $sameCard->uuid_kartu]]));
    echo 'B same-member check-in: '.statuses($sameResults).PHP_EOL;
    echo 'B response details: '.json_encode(array_map(static fn (array $result): array => ['status' => $result['status'], 'message' => $result['json']['message'] ?? null], $sameResults), JSON_THROW_ON_ERROR).PHP_EOL;
    $sameCodes = array_values(array_filter(array_map(static fn (array $result): ?string => $result['json']['data']['kode_member_checkins'] ?? null, $sameResults)));
    if (count(array_filter($sameResults, static fn (array $result): bool => $result['status'] === 201)) !== 1 || count($sameCodes) !== 1 || DB::table('members_checkins')->where('id_member', $sameMember->id_member)->count() !== 1) {
        throw new RuntimeException('Same-member check-in invariant failed.');
    }

    [$memberOne, $cardOne] = fixture($run.'-ONE', true, $createdMembers, $createdMemberships, $createdPayments, $createdCards);
    [$memberTwo, $cardTwo] = fixture($run.'-TWO', true, $createdMembers, $createdMemberships, $createdPayments, $createdCards);
    $differentResults = parallelRequests([
        ['url' => $baseUrl.'/member-checkins', 'token' => $token, 'body' => ['uuid_kartu' => $cardOne->uuid_kartu]],
        ['url' => $baseUrl.'/member-checkins', 'token' => $token, 'body' => ['uuid_kartu' => $cardTwo->uuid_kartu]],
    ]);
    echo 'C different-member check-in: '.statuses($differentResults).PHP_EOL;
    $differentCodes = array_values(array_filter(array_map(static fn (array $result): ?string => $result['json']['data']['kode_member_checkins'] ?? null, $differentResults)));
    if (count(array_filter($differentResults, static fn (array $result): bool => $result['status'] === 201)) !== 2 || count(array_unique($differentCodes)) !== 2) {
        throw new RuntimeException('Different-member check-in invariant failed.');
    }

    [$raceMember, $raceCard] = fixture($run.'-RACE', true, $createdMembers, $createdMemberships, $createdPayments, $createdCards);
    $raceResults = parallelRequests([
        ['url' => $baseUrl.'/members/'.$raceMember->id_member.'/rfid-cards', 'token' => $token, 'body' => ['uuid_kartu' => $run.'-RACE-NEW']],
        ['url' => $baseUrl.'/member-checkins', 'token' => $token, 'body' => ['uuid_kartu' => $raceCard->uuid_kartu]],
    ]);
    echo 'D replacement vs check-in: '.statuses($raceResults).PHP_EOL;
    $activeIds = RfidCard::where('id_member', $raceMember->id_member)->where('status_kartu', 'aktif')->pluck('id_rfid_cards');
    $invalidCheckins = DB::table('members_checkins')->where('id_member', $raceMember->id_member)->whereNotIn('id_rfid_cards', RfidCard::where('id_member', $raceMember->id_member)->pluck('id_rfid_cards'))->count();
    if ($activeIds->count() !== 1 || $invalidCheckins !== 0) {
        throw new RuntimeException('Replacement/check-in invariant failed.');
    }

    $today = now('Asia/Jakarta')->format('Ymd');
    $codes = DB::table('members_checkins')->whereIn('id_member', [$memberOne->id_member, $memberTwo->id_member])->pluck('kode_member_checkins')->all();
    $counter = (int) DB::table('counter_kode')->where('jenis_kode', 'CHK')->whereDate('tanggal_kode', now('Asia/Jakarta')->toDateString())->value('nilai_terakhir');
    if (count($codes) !== count(array_unique($codes)) || $counter < max(array_map(static fn (string $code): int => (int) substr($code, -4), $codes))) {
        throw new RuntimeException('CHK counter invariant failed.');
    }
    echo 'CHK counter uniqueness/integrity: passed for '.$today.PHP_EOL;
    echo "All RFID/check-in concurrency invariants passed.\n";
} finally {
    $fixtureCardIds = $createdMembers ? DB::table('rfid_cards')->whereIn('id_member', $createdMembers)->pluck('id_rfid_cards')->all() : [];
    if ($fixtureCardIds) {
        DB::table('members_checkins')->whereIn('id_rfid_cards', $fixtureCardIds)->delete();
    }
    if ($createdPayments) {
        DB::table('pembayaran_membership')->whereIn('id_pembayaran_membership', $createdPayments)->delete();
    }
    if ($createdMemberships) {
        DB::table('membership')->whereIn('id_membership', $createdMemberships)->delete();
    }
    if ($fixtureCardIds) {
        DB::table('rfid_cards')->whereIn('id_rfid_cards', $fixtureCardIds)->delete();
    }
    if ($createdMembers) {
        DB::table('members')->whereIn('id_member', $createdMembers)->delete();
    }
}
