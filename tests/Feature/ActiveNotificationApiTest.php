<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\PermintaanPembelian;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ActiveNotificationApiTest extends TestCase
{
    use DatabaseTransactions;

    private Pengguna $owner;

    private Pengguna $admin;

    private Pengguna $otherAdmin;

    private Pengguna $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $roles = DB::table('role')->pluck('id_role', 'nama_role');
        $this->owner = $this->user('notification-owner', $roles['Owner']);
        $this->admin = $this->user('notification-admin', $roles['Admin']);
        $this->otherAdmin = $this->user('notification-other-admin', $roles['Admin']);
        $this->kasir = $this->user('notification-kasir', $roles['Kasir']);
    }

    public function test_owner_gets_only_pending_requests_from_all_admins(): void
    {
        $pending = $this->request($this->admin, 'pending-owner');
        $otherPending = $this->request($this->otherAdmin, 'pending-other-owner');
        $approved = $this->request($this->admin, 'approved-owner', 'disetujui');
        $rejected = $this->request($this->otherAdmin, 'rejected-owner', 'ditolak');

        $response = $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/v1/notifications/active?per_page=100')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.entity_type', 'permintaan_pembelian');

        $this->assertSame(
            [$otherPending->id_permintaan, $pending->id_permintaan],
            collect($response->json('data'))->pluck('entity_id')->all(),
        );
        $response->assertJsonFragment([
            'event_key' => "purchase-request:{$pending->id_permintaan}:pending",
            'type' => 'purchase_request_pending',
            'entity_id' => $pending->id_permintaan,
            'status' => 'pending',
        ]);
        $response->assertJsonMissing(['entity_id' => $approved->id_permintaan]);
        $response->assertJsonMissing(['entity_id' => $rejected->id_permintaan]);
    }

    public function test_admin_gets_only_own_final_decisions_and_correct_event_types(): void
    {
        $approved = $this->request($this->admin, 'approved-admin', 'disetujui');
        $rejected = $this->request($this->admin, 'rejected-admin', 'ditolak');
        $other = $this->request($this->otherAdmin, 'other-admin', 'disetujui');
        $pending = $this->request($this->admin, 'pending-admin');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/notifications/active?per_page=100')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $response->assertJsonFragment([
            'event_key' => "purchase-request:{$approved->id_permintaan}:approved",
            'type' => 'purchase_request_approved',
            'status' => 'disetujui',
        ]);
        $response->assertJsonFragment([
            'event_key' => "purchase-request:{$rejected->id_permintaan}:rejected",
            'type' => 'purchase_request_rejected',
            'status' => 'ditolak',
        ]);
        $response->assertJsonMissing(['entity_id' => $other->id_permintaan]);
        $response->assertJsonMissing(['entity_id' => $pending->id_permintaan]);
    }

    public function test_admin_pagination_is_complete_and_stable_for_equal_timestamps(): void
    {
        $timestamp = Carbon::parse('2026-11-17 10:00:00', 'Asia/Jakarta');
        $requests = collect();

        foreach (range(1, 3) as $number) {
            $requests->push($this->request(
                $this->admin,
                "page-admin-{$number}",
                'disetujui',
                $timestamp,
            ));
        }

        $pageOne = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/notifications/active?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
        $pageTwo = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/notifications/active?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 3);

        $expected = $requests->sortByDesc('id_permintaan')->pluck('id_permintaan')->values()->all();
        $actual = array_merge(
            collect($pageOne->json('data'))->pluck('entity_id')->all(),
            collect($pageTwo->json('data'))->pluck('entity_id')->all(),
        );
        $this->assertSame($expected, $actual);

        $eventKeys = collect($pageOne->json('data'))
            ->merge($pageTwo->json('data'))
            ->pluck('event_key');
        $this->assertCount(3, $eventKeys->unique());
    }

    public function test_response_does_not_expose_acknowledgement_or_toast_fields(): void
    {
        $request = $this->request($this->admin, 'response-fields', 'disetujui');

        $item = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/notifications/active')
            ->assertOk()
            ->json('data.0');

        $this->assertSame("purchase-request:{$request->id_permintaan}:approved", $item['event_key']);
        $this->assertArrayHasKey('event_key', $item);
        $this->assertArrayHasKey('type', $item);
        $this->assertArrayHasKey('entity_type', $item);
        $this->assertArrayHasKey('entity_id', $item);
        $this->assertArrayHasKey('entity_code', $item);
        $this->assertArrayHasKey('status', $item);
        $this->assertArrayHasKey('created_at', $item);
        $this->assertArrayNotHasKey('id', $item);
        $this->assertArrayNotHasKey('recipient_id', $item);
        $this->assertArrayNotHasKey('read_at', $item);
        $this->assertArrayNotHasKey('toast_shown', $item);
        $this->assertArrayNotHasKey('action', $item);
    }

    public function test_kasir_is_forbidden_and_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/notifications/active')->assertUnauthorized();
        $this->actingAs($this->kasir, 'sanctum')
            ->getJson('/api/v1/notifications/active')
            ->assertForbidden();
    }

    private function user(string $username, int $roleId): Pengguna
    {
        return Pengguna::create([
            'id_role' => $roleId,
            'username' => $username,
            'password' => Hash::make('password'),
            'nama_lengkap' => $username,
            'email' => null,
        ]);
    }

    private function request(
        Pengguna $applicant,
        string $suffix,
        string $status = 'pending',
        ?Carbon $approvedAt = null,
    ): PermintaanPembelian {
        $requestedAt = Carbon::parse('2026-11-17 09:00:00', 'Asia/Jakarta')
            ->addSeconds(PermintaanPembelian::query()->count());
        $approvedAt ??= $requestedAt->copy()->addHour();

        return PermintaanPembelian::create([
            'id_pengaju' => $applicant->id_pengguna,
            'id_penyetuju' => $status === 'pending' ? null : $this->owner->id_pengguna,
            'kode_permintaan' => 'NOTIF-'.strtoupper($suffix).'-'.uniqid(),
            'tanggal_permintaan' => $requestedAt,
            'status_permintaan' => $status,
            'tanggal_persetujuan' => $status === 'pending' ? null : $approvedAt,
            'alasan' => 'Notification test',
        ]);
    }
}
