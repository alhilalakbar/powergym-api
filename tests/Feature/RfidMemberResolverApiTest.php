<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberCheckin;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Pengguna;
use App\Models\RfidCard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RfidMemberResolverApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kasir_can_resolve_active_card_and_member_without_side_effects(): void
    {
        $member = $this->activeMember();
        $card = RfidCard::create([
            'id_member' => $member->id_member,
            'uuid_kartu' => 'RESOLVE-'.uniqid(),
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'aktif',
        ]);
        $counts = $this->counts($member);

        $this->asKasir()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu='.urlencode($card->uuid_kartu))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_member', $member->id_member)
            ->assertJsonPath('data.kode_member', $member->kode_member)
            ->assertJsonPath('data.nama_member', $member->nama_member)
            ->assertJsonPath('data.tanggal_daftar', $member->tanggal_daftar->format('Y-m-d'))
            ->assertJsonPath('data.status_member', 'aktif')
            ->assertJsonPath('data.id_rfid_cards', $card->id_rfid_cards)
            ->assertJsonPath('data.uuid_kartu', $card->uuid_kartu)
            ->assertJsonPath('data.status_kartu', 'aktif');

        $this->assertSame($counts, $this->counts($member));
        $this->assertSame('aktif', $card->fresh()->status_kartu);
    }

    public function test_owner_can_resolve_active_card_with_the_same_read_only_response(): void
    {
        $member = $this->activeMember();
        $card = RfidCard::create([
            'id_member' => $member->id_member,
            'uuid_kartu' => 'OWNER-RESOLVE-'.uniqid(),
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'aktif',
        ]);

        $this->asOwner()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu='.$card->uuid_kartu)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_member', $member->id_member)
            ->assertJsonPath('data.id_rfid_cards', $card->id_rfid_cards)
            ->assertJsonPath('data.uuid_kartu', $card->uuid_kartu)
            ->assertJsonPath('data.status_kartu', 'aktif');
    }

    public function test_owner_can_search_global_rfid_cards_without_mutation(): void
    {
        $member = $this->activeMember();
        $card = RfidCard::create([
            'id_member' => $member->id_member,
            'uuid_kartu' => 'GLOBAL-'.uniqid(),
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'nonaktif',
        ]);
        $before = RfidCard::count();

        $this->asOwner()
            ->getJson('/api/v1/rfid-cards?search='.urlencode($card->uuid_kartu).'&status_kartu=all')
            ->assertOk()
            ->assertJsonPath('data.0.id_rfid_cards', $card->id_rfid_cards)
            ->assertJsonPath('data.0.uuid_kartu', $card->uuid_kartu)
            ->assertJsonPath('data.0.status_kartu', 'nonaktif')
            ->assertJsonPath('data.0.member.nama_member', $member->nama_member)
            ->assertJsonPath('meta.total', 1);

        $this->asOwner()
            ->getJson('/api/v1/rfid-cards?search='.urlencode($card->uuid_kartu).'&status_kartu=aktif')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->asKasir()->getJson('/api/v1/rfid-cards')->assertForbidden();
        $this->assertSame($before, RfidCard::count());
    }

    public function test_resolver_returns_expected_conflicts(): void
    {
        $this->asKasir()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu=UNKNOWN-'.uniqid())
            ->assertNotFound()->assertJsonPath('errors.reason', 'uid_not_found');

        $member = $this->activeMember();
        $inactiveCard = RfidCard::create([
            'id_member' => $member->id_member,
            'uuid_kartu' => 'INACTIVE-'.uniqid(),
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'nonaktif',
        ]);
        $this->asKasir()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu='.$inactiveCard->uuid_kartu)
            ->assertConflict()->assertJsonPath('errors.reason', 'card_inactive');

        $inactiveMember = $this->activeMember();
        $inactiveMember->update(['status_member' => 'nonaktif']);
        $inactiveMemberCard = RfidCard::create([
            'id_member' => $inactiveMember->id_member,
            'uuid_kartu' => 'MEMBER-INACTIVE-'.uniqid(),
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'aktif',
        ]);
        $this->asKasir()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu='.$inactiveMemberCard->uuid_kartu)
            ->assertConflict()->assertJsonPath('errors.reason', 'member_inactive');
    }

    public function test_resolver_validates_and_preserves_authorization(): void
    {
        $this->getJson('/api/v1/rfid-cards/resolve?uuid_kartu=anything')->assertUnauthorized();
        $this->asOwner()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu=anything')
            ->assertNotFound()
            ->assertJsonPath('errors.reason', 'uid_not_found');
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/rfid-cards/resolve?uuid_kartu=anything')->assertForbidden();
        $this->asKasir()->getJson('/api/v1/rfid-cards/resolve')->assertUnprocessable();
        $this->asKasir()->getJson('/api/v1/rfid-cards/resolve?uuid_kartu='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_owner_cannot_register_replace_or_checkin_from_resolver_access(): void
    {
        $member = $this->activeMember();
        $uid = 'OWNER-REGISTER-'.uniqid();
        $this->asOwner()->postJson('/api/v1/members/'.$member->id_member.'/rfid-cards', [
            'uuid_kartu' => $uid,
        ])->assertForbidden();
        $this->assertDatabaseMissing('rfid_cards', [
            'id_member' => $member->id_member,
            'uuid_kartu' => $uid,
        ]);
        $this->asOwner()->postJson('/api/v1/member-checkins', [
            'uuid_kartu' => 'OWNER-CHECKIN-'.uniqid(),
        ])->assertForbidden();
    }

    public function test_registration_unique_constraint_prevents_duplicate_uuid(): void
    {
        $member = $this->activeMember();
        $uid = 'UNIQUE-'.uniqid();
        RfidCard::create([
            'id_member' => $member->id_member,
            'uuid_kartu' => $uid,
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'aktif',
        ]);
        $other = $this->activeMember();

        $this->asKasir()->postJson('/api/v1/members/'.$other->id_member.'/rfid-cards', ['uuid_kartu' => $uid])
            ->assertConflict();
        $this->assertSame(1, RfidCard::where('uuid_kartu', $uid)->count());
    }

    public function test_existing_checkin_preview_still_works(): void
    {
        $member = $this->activeMember();
        $card = RfidCard::create([
            'id_member' => $member->id_member,
            'uuid_kartu' => 'CHECKIN-'.uniqid(),
            'tanggal_terbit' => now('Asia/Jakarta'),
            'status_kartu' => 'aktif',
        ]);

        $this->asKasir()->getJson('/api/v1/member-checkins/preview?uuid_kartu='.$card->uuid_kartu)
            ->assertConflict()->assertJsonPath('errors.reason', 'membership_ineligible');
    }

    public function test_member_status_returns_latest_membership_and_latest_payment_status(): void
    {
        $member = $this->activeMember();
        $package = PaketMembership::firstOrFail();
        $membership = Membership::create([
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => now()->subMonth()->toDateString(),
            'tanggal_berakhir' => now()->subDay()->toDateString(),
            'status_membership' => 'kedaluwarsa',
        ]);
        PembayaranMembership::create([
            'id_membership' => $membership->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'STATUS-OLD-'.uniqid(),
            'tanggal_pembayaran' => now()->subMonth(),
            'jumlah_pembayaran' => $package->harga,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'berhasil',
        ]);

        $pending = Membership::create([
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_berakhir' => now()->toDateString(),
            'status_membership' => 'pending',
        ]);
        $firstPayment = PembayaranMembership::create([
            'id_membership' => $pending->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'STATUS-PENDING-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => $package->harga,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'dibatalkan',
        ]);
        PembayaranMembership::create([
            'id_membership' => $pending->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'STATUS-PENDING-LATEST-'.uniqid(),
            'tanggal_pembayaran' => now()->addSecond(),
            'jumlah_pembayaran' => $package->harga,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'pending',
        ]);

        $this->asKasir()->getJson('/api/v1/member-status?id_member='.$member->id_member)
            ->assertOk()
            ->assertJsonPath('data.membership', null)
            ->assertJsonPath('data.last_membership.id_membership', $pending->id_membership)
            ->assertJsonPath('data.last_membership.nama_paket', $package->nama_paket_membership)
            ->assertJsonPath('data.last_membership.status_membership', 'pending')
            ->assertJsonPath('data.last_membership.status_pembayaran', 'pending');

        $this->assertSame('dibatalkan', $firstPayment->fresh()->status_pembayaran);
    }

    public function test_member_status_returns_null_last_membership_without_history(): void
    {
        $member = $this->activeMember();

        $this->asKasir()->getJson('/api/v1/member-status?id_member='.$member->id_member)
            ->assertOk()
            ->assertJsonPath('data.membership', null)
            ->assertJsonPath('data.last_membership', null);
    }

    public function test_member_status_keeps_active_membership_semantics_and_handles_missing_payment(): void
    {
        $member = $this->activeMember();
        $package = PaketMembership::firstOrFail();
        $active = Membership::create([
            'id_member' => $member->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_berakhir' => now()->addMonth()->toDateString(),
            'status_membership' => 'aktif',
        ]);
        PembayaranMembership::create([
            'id_membership' => $active->id_membership,
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_pembayaran_membership' => 'STATUS-ACTIVE-'.uniqid(),
            'tanggal_pembayaran' => now(),
            'jumlah_pembayaran' => $package->harga,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'berhasil',
        ]);

        $this->asKasir()->getJson('/api/v1/member-status?id_member='.$member->id_member)
            ->assertOk()
            ->assertJsonPath('data.membership.status_membership', 'aktif')
            ->assertJsonPath('data.membership.nama_paket', $package->nama_paket_membership)
            ->assertJsonPath('data.last_membership.status_pembayaran', 'berhasil');

        $withoutPayment = $this->activeMember();
        Membership::create([
            'id_member' => $withoutPayment->id_member,
            'id_paket_membership' => $package->id_paket_membership,
            'harga_paket_snapshot' => $package->harga,
            'durasi_paket_snapshot' => $package->durasi,
            'tanggal_mulai' => now()->subMonth()->toDateString(),
            'tanggal_berakhir' => now()->subDay()->toDateString(),
            'status_membership' => 'kedaluwarsa',
        ]);

        $this->asKasir()->getJson('/api/v1/member-status?id_member='.$withoutPayment->id_member)
            ->assertOk()
            ->assertJsonPath('data.membership', null)
            ->assertJsonPath('data.last_membership.status_membership', 'kedaluwarsa')
            ->assertJsonPath('data.last_membership.status_pembayaran', null);
    }

    private function activeMember(): Member
    {
        return Member::create([
            'kode_member' => 'RES-MBR-'.uniqid(),
            'nama_member' => 'Resolver Member',
            'tanggal_daftar' => now('Asia/Jakarta')->toDateString(),
            'status_member' => 'aktif',
        ]);
    }

    private function counts(Member $member): array
    {
        return [
            'memberships' => Membership::where('id_member', $member->id_member)->count(),
            'payments' => PembayaranMembership::whereHas('membership', fn ($query) => $query->where('id_member', $member->id_member))->count(),
            'checkins' => MemberCheckin::where('id_member', $member->id_member)->count(),
        ];
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }

    private function asOwner(): self
    {
        return $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
    }
}
