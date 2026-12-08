<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Pengguna;
use App\Models\RfidCard;
use App\Services\MembershipPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MembershipPaymentApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_payment_lifecycle_filters_and_method_filter(): void
    {
        $member = Member::firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create([
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => '2026-11-01',
            'tanggal_berakhir' => '2026-12-01',
            'status_membership' => 'pending',
        ]);
        $pending = PembayaranMembership::create([
            'id_membership' => $membership->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'PAY-LIFE-PENDING-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => 100,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'pending',
        ]);
        $success = PembayaranMembership::create([
            'id_membership' => $membership->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'PAY-LIFE-SUCCESS-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => 200,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'berhasil',
        ]);
        $cancelled = PembayaranMembership::create([
            'id_membership' => $membership->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'PAY-LIFE-CANCEL-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => 300,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'dibatalkan',
        ]);

        $this->asKasir()->getJson('/api/v1/payments?lifecycle=berjalan&metode_pembayaran=tunai')
            ->assertOk()->assertJsonFragment(['id_pembayaran_membership' => $pending->id_pembayaran_membership])
            ->assertJsonMissing(['id_pembayaran_membership' => $success->id_pembayaran_membership]);
        $history = $this->asKasir()->getJson('/api/v1/payments?lifecycle=riwayat&per_page=100')
            ->assertOk();
        $this->assertGreaterThanOrEqual(2, $history->json('meta.total'));
        $history->assertJsonFragment(['id_pembayaran_membership' => $success->id_pembayaran_membership]);
        $history->assertJsonFragment(['id_pembayaran_membership' => $cancelled->id_pembayaran_membership]);
        $this->asKasir()->getJson('/api/v1/payments?lifecycle=semua')
            ->assertOk()->assertJsonFragment(['id_pembayaran_membership' => $pending->id_pembayaran_membership])
            ->assertJsonFragment(['id_pembayaran_membership' => $success->id_pembayaran_membership])
            ->assertJsonFragment(['id_pembayaran_membership' => $cancelled->id_pembayaran_membership]);
        $this->asKasir()->getJson('/api/v1/payments?lifecycle=invalid')->assertUnprocessable();
    }

    public function test_payment_list_searches_by_code_and_member_name(): void
    {
        $member = Member::firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create([
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => '2026-11-01',
            'tanggal_berakhir' => '2026-12-01',
            'status_membership' => 'pending',
        ]);
        $payment = PembayaranMembership::create([
            'id_membership' => $membership->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'PAY-SEARCH-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => 100,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'pending',
        ]);

        $this->asKasir()->getJson('/api/v1/payments?search='.urlencode($payment->kode_pembayaran_membership))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id_pembayaran_membership', $payment->id_pembayaran_membership);

        $this->asKasir()->getJson('/api/v1/payments?search='.urlencode($member->nama_member))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id_pembayaran_membership', $payment->id_pembayaran_membership);
    }

    public function test_membership_payment_and_activation_are_atomic(): void
    {
        $member = Member::whereDoesntHave('memberships')->whereDoesntHave('rfidCards')->firstOrFail();
        $package = PaketMembership::where('kode_paket_membership', 'PKT-0001')->firstOrFail();

        $membership = $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership])->assertCreated()->json('data');
        $this->assertSame('pending', $membership['status_membership']);

        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $membership['id_membership'], 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^PAY-\d{8}-\d{4}$/', $payment['kode_pembayaran_membership']);
        $this->assertSame('pending', $payment['status_pembayaran']);

        $expected = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $response = $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertOk()->assertJsonPath('data.status_pembayaran', 'berhasil');
        $this->assertSame('aktif', Membership::findOrFail($membership['id_membership'])->status_membership);
        $this->assertSame($expected, PembayaranMembership::findOrFail($payment['id_pembayaran_membership'])->getRawOriginal('waktu_pembayaran_berhasil'));
        $this->assertSame(
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $expected, 'Asia/Jakarta')->toISOString(true),
            $response->json('data.waktu_pembayaran_berhasil'),
        );
        $this->assertStringEndsWith('+07:00', $response->json('data.waktu_pembayaran_berhasil'));
    }

    public function test_qris_requires_private_proof_and_supports_cancel_and_terminal_lock(): void
    {
        $this->fakeStorage('membership_payment_proofs');
        $member = Member::whereDoesntHave('memberships')->whereDoesntHave('rfidCards')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $membership->id_membership, 'metode_pembayaran' => 'qris'])->assertCreated()->json('data');
        $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertConflict();
        $this->asKasir()->post('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/proof', ['bukti_pembayaran' => UploadedFile::fake()->image('proof.png')])->assertOk();
        $stored = PembayaranMembership::findOrFail($payment['id_pembayaran_membership'])->bukti_pembayaran;
        Storage::disk('membership_payment_proofs')->assertExists($stored);
        $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/cancel')->assertOk();
        $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertConflict();
    }

    public function test_renewal_preserves_history_and_does_not_charge_rfid_fee(): void
    {
        $member = Member::where('kode_member', 'MBR-0001')->firstOrFail();
        $package = PaketMembership::where('kode_paket_membership', 'PKT-0001')->firstOrFail();
        RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RENEWAL-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'aktif']);
        $membership = $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership])->assertCreated()->json('data');
        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $membership['id_membership'], 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        $this->assertSame(number_format((float) $package->harga, 2, '.', ''), $payment['jumlah_pembayaran']);
        $this->assertGreaterThan(0, Membership::where('id_member', $member->id_member)->count());
    }

    public function test_membership_payment_endpoints_require_kasir_and_authentication(): void
    {
        $this->getJson('/api/v1/payments')->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')->getJson('/api/v1/payments')->assertForbidden();
        $this->asKasir()->getJson('/api/v1/payments/99999999')->assertNotFound();
    }

    public function test_payment_list_includes_member_and_package_relationships(): void
    {
        $member = Member::firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create([
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_berakhir' => now()->toDateString(),
            'status_membership' => 'pending',
        ]);
        $payment = PembayaranMembership::create([
            'id_membership' => $membership->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'PAY-RELATION-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => $package->harga,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'pending',
        ]);
        $payment = $payment->fresh('membership');
        $membership = $payment->membership;
        $this->assertNotNull($membership);
        $this->assertNotNull($membership->member);
        $this->assertNotNull($membership->paket);

        $response = $this->asKasir()->getJson('/api/v1/payments?per_page=100')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [[
                    'membership' => ['member', 'paket'],
                ]],
                'meta',
            ]);

        $row = collect($response->json('data'))
            ->firstWhere('id_pembayaran_membership', $payment->id_pembayaran_membership);

        $this->assertSame($membership->member->id_member, $row['membership']['member']['id_member']);
        $this->assertSame($membership->member->kode_member, $row['membership']['member']['kode_member']);
        $this->assertSame($membership->member->nama_member, $row['membership']['member']['nama_member']);
        $this->assertSame($membership->paket->id_paket_membership, $row['membership']['paket']['id_paket_membership']);
        $this->assertSame($membership->paket->nama_paket_membership, $row['membership']['paket']['nama_paket_membership']);

        $this->asKasir()->getJson('/api/v1/payments/'.$payment->id_pembayaran_membership)
            ->assertOk()
            ->assertJsonPath('data.id_pembayaran_membership', $payment->id_pembayaran_membership);
    }

    public function test_membership_rejects_missing_member_and_package(): void
    {
        $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => 99999999, 'id_paket_membership' => 1])->assertUnprocessable();
        $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => Member::firstOrFail()->id_member, 'id_paket_membership' => 99999999])->assertUnprocessable();
    }

    public function test_one_membership_cannot_have_two_payments(): void
    {
        $member = Member::where('kode_member', 'MBR-0001')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $body = ['id_membership' => $membership->id_membership, 'metode_pembayaran' => 'tunai'];
        $this->asKasir()->postJson('/api/v1/payments', $body)->assertCreated();
        $this->asKasir()->postJson('/api/v1/payments', $body)->assertConflict();
        $this->assertSame(1, PembayaranMembership::where('id_membership', $membership->id_membership)->count());
    }

    public function test_cash_payment_activates_pending_membership_and_success_is_terminal(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $membership->id_membership, 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertOk();
        $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/cancel')->assertConflict();
        $this->assertSame('aktif', $membership->fresh()->status_membership);
    }

    public function test_membership_payment_uses_snapshot_price_without_rfid_fee_for_cash_and_qris(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        $newMembership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $first = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $newMembership->id_membership, 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        $this->assertSame(number_format((float) $package->harga, 2, '.', ''), $first['jumlah_pembayaran']);

        RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'aktif']);
        $renewal = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $second = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $renewal->id_membership, 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        $this->assertSame(number_format((float) $package->harga, 2, '.', ''), $second['jumlah_pembayaran']);

        $qrisMembership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $qris = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $qrisMembership->id_membership, 'metode_pembayaran' => 'qris'])->assertCreated()->json('data');
        $this->assertSame(number_format((float) $package->harga, 2, '.', ''), $qris['jumlah_pembayaran']);
    }

    public function test_renewal_creates_new_record_and_keeps_previous_period(): void
    {
        $member = Member::where('kode_member', 'MBR-0001')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        Membership::where('id_member', $member->id_member)->delete();
        foreach ([['2026-09-01', '2026-10-01'], ['2026-10-01', '2026-11-01']] as [$start, $end]) {
            Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => $start, 'tanggal_berakhir' => $end, 'status_membership' => 'aktif']);
        }
        $old = Membership::where('id_member', $member->id_member)->latest('id_membership')->firstOrFail();
        $oldValues = [$old->tanggal_mulai->toDateString(), $old->tanggal_berakhir->toDateString(), $old->status_membership];
        $new = $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => $member->id_member, 'id_paket_membership' => PaketMembership::firstOrFail()->id_paket_membership])->assertCreated()->json('data');
        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $new['id_membership'], 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertOk();
        $this->assertSame($oldValues, [
            $old->fresh()->tanggal_mulai->toDateString(), $old->fresh()->tanggal_berakhir->toDateString(), $old->fresh()->status_membership,
        ]);
        $this->assertSame(3, Membership::where('id_member', $member->id_member)->count());
    }

    public function test_snapshot_and_renewal_boundaries_use_snapshot_duration(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::where('kode_paket_membership', 'PKT-0001')->firstOrFail();
        $service = app(MembershipPaymentService::class);

        foreach ([
            ['2024-01-31', '2024-02-01'],
            ['2024-02-29', '2024-03-01'],
            ['2024-04-30', '2024-05-01'],
            ['2024-12-31', '2025-01-01'],
        ] as [$ended, $expectedStart]) {
            $previous = Membership::create([
                'id_member' => $member->id_member,
                'id_paket_membership' => $package->id_paket_membership,
                'harga_paket_snapshot' => $package->harga,
                'durasi_paket_snapshot' => $package->durasi,
                'tanggal_mulai' => CarbonImmutable::parse($ended)->subMonth()->toDateString(),
                'tanggal_berakhir' => $ended,
                'status_membership' => 'aktif',
            ]);
            $renewal = Membership::create([
                'id_member' => $member->id_member,
                'id_paket_membership' => $package->id_paket_membership,
                'harga_paket_snapshot' => $package->harga,
                'durasi_paket_snapshot' => 3,
                'tanggal_mulai' => $ended,
                'tanggal_berakhir' => $ended,
                'status_membership' => 'pending',
            ]);
            $payment = PembayaranMembership::create([
                'id_membership' => $renewal->id_membership,
                'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
                'kode_pembayaran_membership' => 'PAY-BOUNDARY-'.uniqid(),
                'tanggal_pembayaran' => $ended.' 10:00:00',
                'jumlah_pembayaran' => $package->harga,
                'metode_pembayaran' => 'tunai',
                'status_pembayaran' => 'pending',
            ]);
            CarbonImmutable::setTestNow(CarbonImmutable::parse($ended, 'Asia/Jakarta')->setTime(12, 0));
            $service->confirm($payment);
            $this->assertSame($expectedStart, $renewal->fresh()->tanggal_mulai->toDateString());
            $expectedEnd = CarbonImmutable::parse($expectedStart)->addMonthsNoOverflow(3)->subDay()->toDateString();
            $this->assertSame($expectedEnd, $renewal->fresh()->tanggal_berakhir->toDateString(), 'Snapshot duration must be used for the 3-month renewal.');
            $payment->delete();
            $previous->delete();
            $renewal->delete();
        }
        CarbonImmutable::setTestNow();
    }

    public function test_client_cannot_submit_membership_snapshot_fields(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::where('status_paket', 'aktif')->firstOrFail();
        $this->asKasir()->postJson('/api/v1/memberships', [
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => 1,
            'durasi_paket_snapshot' => 1,
        ])->assertUnprocessable();
    }

    public function test_inactive_package_is_rejected_for_new_membership(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::where('status_paket', 'aktif')->firstOrFail();
        $package->update(['status_paket' => 'nonaktif']);
        $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership])->assertConflict();
    }

    public function test_membership_snapshots_survive_package_price_and_duration_edit(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::where('status_paket', 'aktif')->firstOrFail();
        $membership = $this->asKasir()->postJson('/api/v1/memberships', ['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership])->assertCreated()->json('data');
        $this->asAdmin()->putJson('/api/v1/paket-membership/'.$package->id_paket_membership, ['harga' => 999999, 'durasi' => 12])->assertOk();
        $stored = Membership::findOrFail($membership['id_membership']);
        $this->assertSame((string) $package->harga, $stored->getRawOriginal('harga_paket_snapshot'));
        $this->assertSame((int) $package->durasi, (int) $stored->durasi_paket_snapshot);
    }

    public function test_activation_failure_rolls_back_payment_and_membership(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $membership->id_membership, 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        Event::listen('eloquent.updated: '.Membership::class, static function (): void {
            throw new \RuntimeException('simulated activation failure');
        });
        try {
            $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertServerError();
        } finally {
            Event::forget('eloquent.updated: '.Membership::class);
        }
        $this->assertSame('pending', PembayaranMembership::findOrFail($payment['id_pembayaran_membership'])->status_pembayaran);
        $this->assertSame('pending', Membership::findOrFail($membership->id_membership)->status_membership);
    }

    public function test_payment_update_failure_rolls_back_membership_activation(): void
    {
        $member = Member::whereDoesntHave('memberships')->firstOrFail();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->toDateString(), 'tanggal_berakhir' => now()->toDateString(), 'status_membership' => 'pending']);
        $payment = $this->asKasir()->postJson('/api/v1/payments', ['id_membership' => $membership->id_membership, 'metode_pembayaran' => 'tunai'])->assertCreated()->json('data');
        Event::listen('eloquent.updated: '.PembayaranMembership::class, static function (): void {
            throw new \RuntimeException('simulated payment failure');
        });
        try {
            $this->asKasir()->postJson('/api/v1/payments/'.$payment['id_pembayaran_membership'].'/confirm')->assertServerError();
        } finally {
            Event::forget('eloquent.updated: '.PembayaranMembership::class);
        }
        $this->assertSame('pending', PembayaranMembership::findOrFail($payment['id_pembayaran_membership'])->status_pembayaran);
        $this->assertSame('pending', Membership::findOrFail($membership->id_membership)->status_membership);
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }

    private function asAdmin(): self
    {
        return $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum');
    }
}
