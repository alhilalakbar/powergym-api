<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberCheckin;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Pengguna;
use App\Models\RfidCard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RfidCheckinApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kasir_can_register_and_replace_card_preserving_history(): void
    {
        $member = $this->memberWithoutCard();
        $first = $this->asKasir()->postJson("/api/v1/members/{$member->id_member}/rfid-cards", ['uuid_kartu' => 'TEST-RFID-'.uniqid()])->assertCreated();
        $this->assertSame('registration', $first->json('data.operation'));
        $old = RfidCard::where('id_member', $member->id_member)->firstOrFail();
        $membershipCount = Membership::where('id_member', $member->id_member)->count();
        $paymentCount = PembayaranMembership::whereHas('membership', fn ($q) => $q->where('id_member', $member->id_member))->count();
        $second = $this->asKasir()->postJson("/api/v1/members/{$member->id_member}/rfid-cards", ['uuid_kartu' => 'TEST-RFID-'.uniqid()])->assertCreated();
        $this->assertSame('replacement', $second->json('data.operation'));
        $this->assertSame('nonaktif', $old->fresh()->status_kartu);
        $this->assertSame(1, RfidCard::where('id_member', $member->id_member)->where('status_kartu', 'aktif')->count());
        $this->assertSame(2, RfidCard::where('id_member', $member->id_member)->count());
        $this->assertSame($membershipCount, Membership::where('id_member', $member->id_member)->count());
        $this->assertSame($paymentCount, PembayaranMembership::whereHas('membership', fn ($q) => $q->where('id_member', $member->id_member))->count());
    }

    public function test_duplicate_uid_is_rejected_even_when_old_card_is_inactive(): void
    {
        $member = $this->memberWithoutCard();
        $uid = 'TEST-RFID-'.uniqid();
        $this->asKasir()->postJson("/api/v1/members/{$member->id_member}/rfid-cards", ['uuid_kartu' => $uid])->assertCreated();
        $this->asKasir()->postJson("/api/v1/members/{$member->id_member}/rfid-cards", ['uuid_kartu' => 'TEST-RFID-'.uniqid()])->assertCreated();
        $other = Member::where('id_member', '!=', $member->id_member)->whereDoesntHave('rfidCards')->firstOrFail();
        $this->asKasir()->postJson("/api/v1/members/{$other->id_member}/rfid-cards", ['uuid_kartu' => $uid])->assertConflict();
    }

    public function test_rfid_endpoints_are_kasir_only_and_require_authentication(): void
    {
        $member = Member::firstOrFail();
        $this->getJson("/api/v1/members/{$member->id_member}/rfid-cards")->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')->getJson("/api/v1/members/{$member->id_member}/rfid-cards")->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')->getJson("/api/v1/members/{$member->id_member}/rfid-cards")->assertForbidden();
    }

    public function test_valid_checkin_uses_backend_operator_and_creates_chk_code(): void
    {
        $member = $this->eligibleMember('TEST-CHECKIN-'.uniqid());
        $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now('Asia/Jakarta'), 'status_kartu' => 'aktif']);
        $response = $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu, 'id_member' => 999999, 'id_pengguna' => 999999, 'tanggal_checkin' => '2000-01-01 00:00:00'])->assertCreated();
        $this->assertMatchesRegularExpression('/^CHK-\d{8}-\d{4}$/', $response->json('data.kode_member_checkins'));
        $checkin = MemberCheckin::findOrFail($response->json('data.id_member_checkins'));
        $this->assertSame($member->id_member, $checkin->id_member);
        $this->assertSame(Pengguna::where('username', 'kasir1')->value('id_pengguna'), $checkin->id_pengguna);
        $this->assertSame(1, DB::table('counter_kode')
            ->where('jenis_kode', 'CHK')
            ->where('tanggal_kode', now('Asia/Jakarta')->toDateString())
            ->count());
    }

    public function test_valid_preview_returns_member_card_membership_and_does_not_write(): void
    {
        $member = $this->eligibleMember('TEST-PREVIEW-'.uniqid());
        $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now('Asia/Jakarta'), 'status_kartu' => 'aktif']);
        $beforeCheckins = MemberCheckin::count();
        $beforeCounters = DB::table('counter_kode')->where('jenis_kode', 'CHK')->count();

        $this->asKasir()->getJson('/api/v1/member-checkins/preview?uuid_kartu='.$card->uuid_kartu)
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.card.uuid_kartu', $card->uuid_kartu)
            ->assertJsonPath('data.member.id_member', $member->id_member)
            ->assertJsonPath('data.member.nama_member', $member->nama_member)
            ->assertJsonPath('data.membership.status_membership', 'aktif')
            ->assertJsonPath('data.last_checkin', null);

        $this->assertSame($beforeCheckins, MemberCheckin::count());
        $this->assertSame($beforeCounters, DB::table('counter_kode')->where('jenis_kode', 'CHK')->count());
    }

    public function test_preview_returns_controlled_reason_codes_for_business_conflicts(): void
    {
        $this->asKasir()->getJson('/api/v1/member-checkins/preview?uuid_kartu=UNKNOWN-'.uniqid())
            ->assertConflict()
            ->assertJsonPath('errors.reason', 'uid_not_found');

        $member = $this->eligibleMember('TEST-PREV-INACT-'.uniqid());
        $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now('Asia/Jakarta'), 'status_kartu' => 'nonaktif']);
        $this->asKasir()->getJson('/api/v1/member-checkins/preview?uuid_kartu='.$card->uuid_kartu)
            ->assertConflict()
            ->assertJsonPath('errors.reason', 'card_inactive');
    }

    public function test_preview_validation_and_authorization_match_endpoint_conventions(): void
    {
        $this->getJson('/api/v1/member-checkins/preview?uuid_kartu=anything')->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/member-checkins/preview?uuid_kartu=anything')->assertForbidden();
        $this->asKasir()->getJson('/api/v1/member-checkins/preview')->assertUnprocessable();
    }

    public function test_existing_checkin_conflict_error_format_has_not_changed(): void
    {
        $response = $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => 'UNKNOWN-'.uniqid()])->assertConflict();
        $this->assertNull($response->json('errors'));
        $this->assertSame('UID RFID tidak ditemukan.', $response->json('message'));
    }

    public function test_invalid_card_member_and_membership_states_are_rejected(): void
    {
        $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => 'UNKNOWN-'.uniqid()])->assertConflict();
        $member = $this->eligibleMember('TEST-INACTIVE-'.uniqid());
        $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'nonaktif']);
        $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertConflict();
        $member->update(['status_member' => 'nonaktif']);
        $card->update(['status_kartu' => 'aktif']);
        $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertConflict();
    }

    public function test_duplicate_checkin_is_blocked_for_ten_minutes_and_allowed_at_boundary(): void
    {
        $member = $this->eligibleMember('TEST-DUP-'.uniqid());
        $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'aktif']);
        MemberCheckin::create(['id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'id_member' => $member->id_member, 'id_rfid_cards' => $card->id_rfid_cards, 'kode_member_checkins' => 'CHK-20200101-'.rand(1000, 9999), 'tanggal_checkin' => now('Asia/Jakarta')->subMinutes(9)]);
        $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertConflict();
        MemberCheckin::query()->where('id_member', $member->id_member)->update(['tanggal_checkin' => now('Asia/Jakarta')->subMinutes(10)->subSecond()]);
        $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertCreated();
    }

    public function test_checkin_interval_boundary_is_deterministic_at_959_600_and_601_seconds(): void
    {
        $base = CarbonImmutable::create(2026, 11, 1, 10, 0, 0, 'Asia/Jakarta');
        CarbonImmutable::setTestNow($base);
        try {
            $member = $this->eligibleMember('TEST-BOUNDARY-'.uniqid());
            $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'aktif']);
            MemberCheckin::create([
                'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
                'id_member' => $member->id_member,
                'id_rfid_cards' => $card->id_rfid_cards,
                'kode_member_checkins' => 'CHK-BOUNDARY-'.uniqid(),
                'tanggal_checkin' => $base,
            ]);

            CarbonImmutable::setTestNow($base->addMinutes(9)->addSeconds(59));
            $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertConflict();

            CarbonImmutable::setTestNow($base->addMinutes(10));
            $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertCreated();

            MemberCheckin::query()->where('id_member', $member->id_member)->latest('id_member_checkins')->firstOrFail()->update(['tanggal_checkin' => $base]);
            CarbonImmutable::setTestNow($base->addMinutes(10)->addSecond());
            $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertCreated();
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_replacement_rolls_back_when_new_card_creation_fails(): void
    {
        $member = $this->memberWithoutCard();
        $old = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'aktif']);
        $membershipCount = Membership::where('id_member', $member->id_member)->count();
        $paymentCount = PembayaranMembership::whereHas('membership', fn ($q) => $q->where('id_member', $member->id_member))->count();
        Event::listen('eloquent.creating: '.RfidCard::class, static function (): void {
            throw new \RuntimeException('simulated replacement card creation failure');
        });
        try {
            $this->asKasir()->postJson("/api/v1/members/{$member->id_member}/rfid-cards", ['uuid_kartu' => 'TEST-RFID-'.uniqid()])->assertServerError();
        } finally {
            Event::forget('eloquent.creating: '.RfidCard::class);
        }
        $this->assertSame('aktif', $old->fresh()->status_kartu);
        $this->assertSame(1, RfidCard::where('id_member', $member->id_member)->count());
        $this->assertSame(1, RfidCard::where('id_member', $member->id_member)->where('status_kartu', 'aktif')->count());
        $this->assertSame($membershipCount, Membership::where('id_member', $member->id_member)->count());
        $this->assertSame($paymentCount, PembayaranMembership::whereHas('membership', fn ($q) => $q->where('id_member', $member->id_member))->count());
    }

    public function test_checkin_history_filters_and_pagination(): void
    {
        $member = $this->eligibleMember('TEST-FILTER-'.uniqid());
        $card = RfidCard::create(['id_member' => $member->id_member, 'uuid_kartu' => 'TEST-RFID-'.uniqid(), 'tanggal_terbit' => now(), 'status_kartu' => 'aktif']);
        $this->asKasir()->postJson('/api/v1/member-checkins', ['uuid_kartu' => $card->uuid_kartu])->assertCreated();
        $this->asKasir()->getJson('/api/v1/member-checkins?id_member='.$member->id_member.'&uuid_kartu='.$card->uuid_kartu.'&per_page=1')->assertOk()->assertJsonPath('meta.per_page', 1)->assertJsonCount(1, 'data');
        $this->asKasir()->getJson('/api/v1/members/'.$member->id_member.'/checkins')->assertOk()->assertJsonFragment(['id_member' => $member->id_member]);
        $this->asKasir()->getJson('/api/v1/member-checkins?date_from=2026-12-31&date_to=2026-01-01')->assertUnprocessable();
    }

    private function memberWithoutCard(): Member
    {
        return Member::whereDoesntHave('rfidCards')->firstOrFail();
    }

    private function eligibleMember(string $code): Member
    {
        $member = Member::create(['kode_member' => $code, 'nama_member' => 'Test Checkin', 'tanggal_daftar' => now()->toDateString(), 'status_member' => 'aktif']);
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => now()->subDay()->toDateString(), 'tanggal_berakhir' => now()->addMonth()->toDateString(), 'status_membership' => 'aktif']);
        PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'kode_pembayaran_membership' => 'PAY-TEST-'.uniqid(), 'tanggal_pembayaran' => now(), 'jumlah_pembayaran' => 1, 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'berhasil']);

        return $member;
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }
}
