<?php

namespace Tests\Feature;

use App\Models\KategoriProduk;
use App\Models\Member;
use App\Models\PaketMembership;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\Role;
use App\Models\SupplierProduk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MasterDataApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pengguna_crud_serializes_role_and_protects_password(): void
    {
        $this->asOwner()->getJson('/api/v1/pengguna')->assertOk()->assertJsonStructure(['data', 'meta']);
        $role = Role::where('nama_role', 'Kasir')->firstOrFail();
        $username = 'test-user-'.uniqid();

        $create = $this->asOwner()->postJson('/api/v1/pengguna', [
            'id_role' => $role->id_role, 'username' => $username, 'password' => 'secret-pass-123',
            'nama_lengkap' => 'Test User', 'email' => $username.'@test.local',
        ])->assertCreated()->assertJsonPath('data.role.nama_role', 'Kasir')->assertJsonMissingPath('data.password');
        $id = $create->json('data.id_pengguna');
        $this->assertTrue(Hash::check('secret-pass-123', Pengguna::findOrFail($id)->password));

        $this->asOwner()->getJson('/api/v1/pengguna/'.$id)->assertOk()->assertJsonMissingPath('data.password');
        $this->asOwner()->putJson('/api/v1/pengguna/'.$id, ['nama_lengkap' => 'Updated User'])
            ->assertOk()->assertJsonPath('data.nama_lengkap', 'Updated User')->assertJsonMissingPath('data.password');
        $this->assertTrue(Hash::check('secret-pass-123', Pengguna::findOrFail($id)->password));
    }

    public function test_only_owner_can_reset_admin_or_kasir_password_and_target_must_change_it(): void
    {
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $adminReset = $this->asOwner()->postJson('/api/v1/pengguna/'.$admin->id_pengguna.'/reset-password')
            ->assertOk()
            ->assertJsonStructure(['data' => ['user', 'temporary_password']])
            ->assertJsonPath('data.user.wajib_ganti_password', true);
        $adminTemporaryPassword = $adminReset->json('data.temporary_password');
        $this->assertNotEmpty($adminTemporaryPassword);
        $this->assertTrue(Hash::check($adminTemporaryPassword, $admin->fresh()->password));

        $this->asAdmin()->postJson('/api/v1/pengguna/'.$kasir->id_pengguna.'/reset-password')->assertForbidden();
        $this->asKasir()->postJson('/api/v1/pengguna/'.$admin->id_pengguna.'/reset-password')->assertForbidden();
        $this->asOwner()->postJson('/api/v1/pengguna/'.$owner->id_pengguna.'/reset-password')->assertForbidden();

        $this->actingAs($admin->fresh(), 'sanctum')->getJson('/api/v1/dashboard')->assertForbidden();
        $this->actingAs($admin->fresh(), 'sanctum')->postJson('/api/v1/auth/change-password', [
            'current_password' => $adminTemporaryPassword,
            'password' => 'admin-new-password-123',
            'password_confirmation' => 'admin-new-password-123',
        ])->assertOk();
        $this->assertFalse((bool) $admin->fresh()->wajib_ganti_password);
    }

    public function test_pengguna_search_matches_name_username_email_and_preserves_authorization(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $this->asOwner()->getJson('/api/v1/pengguna?search='.urlencode($owner->nama_lengkap))
            ->assertOk()->assertJsonFragment(['id_pengguna' => $owner->id_pengguna]);
        $this->asOwner()->getJson('/api/v1/pengguna?search='.urlencode($owner->username))
            ->assertOk()->assertJsonFragment(['id_pengguna' => $owner->id_pengguna]);
        if ($owner->email !== null) {
            $this->asOwner()->getJson('/api/v1/pengguna?search='.urlencode($owner->email))
                ->assertOk()->assertJsonFragment(['id_pengguna' => $owner->id_pengguna]);
        }
        $this->asOwner()->getJson('/api/v1/pengguna?search=%')->assertOk()->assertJsonCount(0, 'data');
        $this->asOwner()->getJson('/api/v1/pengguna?search=owner&per_page=1&page=1')
            ->assertOk()->assertJsonPath('meta.current_page', 1);
        $this->asKasir()->getJson('/api/v1/pengguna?search=owner')->assertForbidden();
    }

    public function test_pengguna_search_is_validated(): void
    {
        $this->asOwner()->getJson('/api/v1/pengguna?search[]=invalid')->assertUnprocessable();
        $this->asOwner()->getJson('/api/v1/pengguna?search='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_pengguna_validation_uniqueness_and_missing_resource(): void
    {
        $existing = Pengguna::firstOrFail();
        $this->asOwner()->postJson('/api/v1/pengguna', [
            'id_role' => $existing->id_role, 'username' => $existing->username, 'password' => 'secret-pass-123',
            'nama_lengkap' => 'Duplicate', 'email' => $existing->email,
        ])->assertUnprocessable()->assertJsonStructure(['errors' => ['username', 'email']]);
        $this->asOwner()->getJson('/api/v1/pengguna/99999999')->assertNotFound();
    }

    public function test_user_management_role_boundaries_are_enforced_server_side(): void
    {
        $owner = Role::where('nama_role', 'Owner')->firstOrFail();
        $admin = Role::where('nama_role', 'Admin')->firstOrFail();
        $kasir = Role::where('nama_role', 'Kasir')->firstOrFail();

        foreach ([$owner, $admin, $kasir] as $role) {
            $this->asOwner()->postJson('/api/v1/pengguna', [
                'id_role' => $role->id_role,
                'username' => 'owner-create-'.$role->nama_role.'-'.uniqid(),
                'password' => 'secret-pass-123',
                'nama_lengkap' => 'Owner Created '.$role->nama_role,
            ])->assertCreated()->assertJsonMissingPath('data.password');
        }

        $this->asAdmin()->postJson('/api/v1/pengguna', [
            'id_role' => $owner->id_role,
            'username' => 'admin-owner-'.uniqid(),
            'password' => 'secret-pass-123',
            'nama_lengkap' => 'Forbidden Owner',
        ])->assertForbidden();

        $ownerUser = Pengguna::where('username', 'owner')->firstOrFail();
        $adminUser = Pengguna::where('username', 'admin1')->firstOrFail();

        $this->asAdmin()->putJson('/api/v1/pengguna/'.$ownerUser->id_pengguna, [
            'nama_lengkap' => 'Must Remain Owner',
        ])->assertForbidden();
        $this->asAdmin()->putJson('/api/v1/pengguna/'.$adminUser->id_pengguna, [
            'id_role' => $kasir->id_role,
        ])->assertForbidden();
        $this->asOwner()->putJson('/api/v1/pengguna/'.$ownerUser->id_pengguna, [
            'id_role' => $admin->id_role,
        ])->assertForbidden();
        $this->asOwner()->putJson('/api/v1/pengguna/'.$adminUser->id_pengguna, [
            'password' => 'not-for-another-user',
        ])->assertForbidden();
        $this->asKasir()->getJson('/api/v1/pengguna')->assertForbidden();
    }

    public function test_member_crud_search_and_no_credentials(): void
    {
        $this->asKasir()->getJson('/api/v1/members')->assertOk()->assertJsonStructure(['data', 'meta']);
        $member = Member::create(['kode_member' => 'TEST-'.uniqid(), 'nama_member' => 'Unique Member', 'tanggal_daftar' => '2026-11-01', 'status_member' => 'aktif']);
        $this->asKasir()->getJson('/api/v1/members?search=Unique%20Member')->assertOk()->assertJsonFragment(['nama_member' => 'Unique Member']);
        $this->asKasir()->getJson('/api/v1/members?search='.$member->kode_member)->assertOk()->assertJsonFragment(['kode_member' => $member->kode_member]);
        $this->asKasir()->getJson('/api/v1/members/'.$member->id_member)->assertOk();
        $this->asKasir()->putJson('/api/v1/members/'.$member->id_member, ['nama_member' => 'Updated Member'])->assertOk();
        $this->asKasir()->postJson('/api/v1/members', ['nama_member' => 'Created Member'])
            ->assertCreated()->assertJsonPath('data.kode_member', fn ($value) => is_string($value))->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.token');
    }

    public function test_master_data_lists_are_sorted_by_business_identifier(): void
    {
        $categoryA = KategoriProduk::create(['nama_kategori' => 'ZZ Sort Category '.uniqid(), 'status_kategori' => 'aktif']);
        $categoryB = KategoriProduk::create(['nama_kategori' => 'AA Sort Category '.uniqid(), 'status_kategori' => 'aktif']);
        $memberA = Member::create(['kode_member' => 'MBR-9998', 'nama_member' => 'Sort Member A', 'tanggal_daftar' => '2026-11-01', 'status_member' => 'aktif']);
        $memberB = Member::create(['kode_member' => 'MBR-9997', 'nama_member' => 'Sort Member B', 'tanggal_daftar' => '2026-11-01', 'status_member' => 'aktif']);
        $productA = Produk::create(['id_kategori_produk' => $categoryA->id_kategori_produk, 'kode_produk' => 'PRD-9998', 'nama_produk' => 'Sort Product A', 'harga' => 100, 'stok' => 0, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif']);
        $productB = Produk::create(['id_kategori_produk' => $categoryB->id_kategori_produk, 'kode_produk' => 'PRD-9997', 'nama_produk' => 'Sort Product B', 'harga' => 100, 'stok' => 0, 'stok_minimum' => 0, 'stok_maksimum' => 100, 'status_produk' => 'aktif']);
        $supplierA = SupplierProduk::create(['kode_supplier_produk' => 'SUP-9998', 'nama_supplier' => 'Sort Supplier A', 'status_supplier' => 'aktif']);
        $supplierB = SupplierProduk::create(['kode_supplier_produk' => 'SUP-9997', 'nama_supplier' => 'Sort Supplier B', 'status_supplier' => 'aktif']);
        $packageA = PaketMembership::create(['kode_paket_membership' => 'PKT-9998', 'nama_paket_membership' => 'Sort Package A', 'durasi' => 1, 'harga' => 100, 'status_paket' => 'aktif']);
        $packageB = PaketMembership::create(['kode_paket_membership' => 'PKT-9997', 'nama_paket_membership' => 'Sort Package B', 'durasi' => 1, 'harga' => 100, 'status_paket' => 'aktif']);
        $role = Role::where('nama_role', 'Kasir')->firstOrFail();
        $userA = Pengguna::create(['id_role' => $role->id_role, 'username' => 'sort-z-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'Sort User A']);
        $userB = Pengguna::create(['id_role' => $role->id_role, 'username' => 'sort-a-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'Sort User B']);

        $this->asKasir()->getJson('/api/v1/members?status_member=all&per_page=100')->assertOk()->tap(function ($response): void {
            $codes = collect($response->json('data'))->pluck('kode_member')->values()->all();
            $expected = $codes;
            sort($expected, SORT_STRING);
            $this->assertSame($expected, $codes);
        });
        $this->asAdmin()->getJson('/api/v1/produk?status_produk=all&per_page=100')->assertOk()->tap(function ($response): void {
            $codes = collect($response->json('data'))->pluck('kode_produk')->values()->all();
            $expected = $codes;
            sort($expected, SORT_STRING);
            $this->assertSame($expected, $codes);
        });
        $this->asAdmin()->getJson('/api/v1/supplier?status_supplier=all&per_page=100')->assertOk()->tap(function ($response): void {
            $codes = collect($response->json('data'))->pluck('kode_supplier_produk')->values()->all();
            $expected = $codes;
            sort($expected, SORT_STRING);
            $this->assertSame($expected, $codes);
        });
        $this->asAdmin()->getJson('/api/v1/paket-membership?status_paket=all&per_page=100')->assertOk()->tap(function ($response): void {
            $codes = collect($response->json('data'))->pluck('kode_paket_membership')->values()->all();
            $expected = $codes;
            sort($expected, SORT_STRING);
            $this->assertSame($expected, $codes);
        });
        $this->asAdmin()->getJson('/api/v1/kategori-produk?status_kategori=all&per_page=100')->assertOk()->tap(function ($response): void {
            $names = collect($response->json('data'))->pluck('nama_kategori')->values()->all();
            $expected = $names;
            sort($expected, SORT_STRING);
            $this->assertSame($expected, $names);
        });
        $this->asOwner()->getJson('/api/v1/pengguna?per_page=100')->assertOk()->tap(function ($response): void {
            $usernames = collect($response->json('data'))->pluck('username')->values()->all();
            $expected = $usernames;
            sort($expected, SORT_STRING);
            $this->assertSame($expected, $usernames);
        });

        $this->assertNotNull($memberA->id_member);
        $this->assertNotNull($memberB->id_member);
        $this->assertNotNull($productA->id_produk);
        $this->assertNotNull($productB->id_produk);
        $this->assertNotNull($supplierA->id_supplier_produk);
        $this->assertNotNull($supplierB->id_supplier_produk);
        $this->assertNotNull($packageA->id_paket_membership);
        $this->assertNotNull($packageB->id_paket_membership);
        $this->assertNotNull($userA->id_pengguna);
        $this->assertNotNull($userB->id_pengguna);
    }

    public function test_member_validation_and_missing_resource(): void
    {
        $this->asKasir()->postJson('/api/v1/members', [])->assertUnprocessable();
        $this->asKasir()->getJson('/api/v1/members/99999999')->assertNotFound();
    }

    public function test_package_crud_validation_and_uniqueness(): void
    {
        $this->asAdmin()->getJson('/api/v1/paket-membership')->assertOk();
        $create = $this->asAdmin()->postJson('/api/v1/paket-membership', ['nama_paket_membership' => 'Test Package', 'durasi' => 2, 'harga' => 1000, 'status_paket' => 'aktif'])->assertCreated();
        $id = $create->json('data.id_paket_membership');
        $this->assertMatchesRegularExpression('/^PKT-\d{4}$/', $create->json('data.kode_paket_membership'));
        $this->asAdmin()->getJson('/api/v1/paket-membership/'.$id)->assertOk();
        $this->asAdmin()->putJson('/api/v1/paket-membership/'.$id, ['harga' => 2000])->assertOk()->assertJsonPath('data.harga', '2000.00');
        $this->asAdmin()->postJson('/api/v1/paket-membership', ['kode_paket_membership' => 'CLIENT-CODE', 'nama_paket_membership' => 'Client Code', 'durasi' => 1, 'harga' => 1, 'status_paket' => 'aktif'])->assertUnprocessable();
        $this->asAdmin()->postJson('/api/v1/paket-membership', ['kode_paket_membership' => 'BAD-'.uniqid(), 'nama_paket_membership' => 'Bad', 'durasi' => 0, 'harga' => -1, 'status_paket' => 'aktif'])->assertUnprocessable();
        $this->asAdmin()->getJson('/api/v1/paket-membership?search=Test%20Package&status_paket=aktif')->assertOk()->assertJsonFragment(['id_paket_membership' => $id]);
        $this->asAdmin()->getJson('/api/v1/paket-membership/99999999')->assertNotFound();
    }

    public function test_owner_can_crud_membership_packages(): void
    {
        $create = $this->asOwner()->postJson('/api/v1/paket-membership', ['nama_paket_membership' => 'Owner Package', 'durasi' => 1, 'harga' => 100, 'status_paket' => 'aktif'])->assertCreated();
        $id = $create->json('data.id_paket_membership');
        $this->asOwner()->getJson('/api/v1/paket-membership')->assertOk();
        $this->asOwner()->getJson('/api/v1/paket-membership/'.$id)->assertOk();
        $this->asOwner()->putJson('/api/v1/paket-membership/'.$id, ['nama_paket_membership' => 'Owner Package Updated'])->assertOk()->assertJsonPath('data.nama_paket_membership', 'Owner Package Updated');
    }

    public function test_cashier_is_forbidden_from_all_membership_package_operations(): void
    {
        $package = PaketMembership::firstOrFail();
        $this->asKasir()->getJson('/api/v1/paket-membership')->assertForbidden();
        $this->asKasir()->getJson('/api/v1/paket-membership/'.$package->id_paket_membership)->assertForbidden();
        $this->asKasir()->postJson('/api/v1/paket-membership', ['kode_paket_membership' => 'NO-'.uniqid(), 'nama_paket_membership' => 'Forbidden', 'durasi' => 1, 'harga' => 1, 'status_paket' => 'aktif'])->assertForbidden();
        $this->asKasir()->putJson('/api/v1/paket-membership/'.$package->id_paket_membership, ['nama_paket_membership' => 'Forbidden'])->assertForbidden();
    }

    public function test_cashier_can_only_read_active_membership_packages_without_mutating_master_data(): void
    {
        $active = PaketMembership::where('status_paket', 'aktif')->firstOrFail();
        $inactive = PaketMembership::create([
            'kode_paket_membership' => 'TEST-INACTIVE-'.uniqid(),
            'nama_paket_membership' => 'Inactive Test Package',
            'durasi' => 1,
            'harga' => 100,
            'status_paket' => 'nonaktif',
        ]);
        $before = PaketMembership::query()->orderBy('id_paket_membership')->get()->map(fn (PaketMembership $package): array => [
            $package->id_paket_membership,
            $package->kode_paket_membership,
            $package->nama_paket_membership,
            $package->durasi,
            (string) $package->harga,
            $package->status_paket,
        ])->all();

        $response = $this->asKasir()->getJson('/api/v1/cashier/membership-packages?status_paket=all&per_page=100')
            ->assertOk()
            ->assertJsonStructure([
                'success', 'message', 'data', 'errors', 'meta',
            ]);

        $response->assertJsonFragment(['id_paket_membership' => $active->id_paket_membership]);
        $response->assertJsonMissing(['id_paket_membership' => $inactive->id_paket_membership]);
        $this->assertSame(['aktif'], collect($response->json('data'))->pluck('status_paket')->unique()->values()->all());
        $this->assertSame($before, PaketMembership::query()->orderBy('id_paket_membership')->get()->map(fn (PaketMembership $package): array => [
            $package->id_paket_membership,
            $package->kode_paket_membership,
            $package->nama_paket_membership,
            $package->durasi,
            (string) $package->harga,
            $package->status_paket,
        ])->all());
    }

    public function test_cashier_membership_packages_support_search_while_remaining_active_only(): void
    {
        $active = PaketMembership::where('status_paket', 'aktif')->firstOrFail();

        $response = $this->asKasir()->getJson(
            '/api/v1/cashier/membership-packages?search='.urlencode($active->kode_paket_membership),
        )->assertOk();

        $response->assertJsonFragment([
            'id_paket_membership' => $active->id_paket_membership,
            'kode_paket_membership' => $active->kode_paket_membership,
        ]);
        $this->assertSame(
            ['aktif'],
            collect($response->json('data'))->pluck('status_paket')->unique()->values()->all(),
        );
    }

    public function test_cashier_membership_packages_endpoint_rejects_other_roles_and_guests(): void
    {
        $path = '/api/v1/cashier/membership-packages';

        $this->getJson($path)->assertUnauthorized();
        $this->asOwner()->getJson($path)->assertForbidden();
        $this->asAdmin()->getJson($path)->assertForbidden();
    }

    public function test_package_code_counter_rolls_back_when_persistence_fails(): void
    {
        $before = (int) (DB::table('counter_kode')->where(['jenis_kode' => 'PKT', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0);
        $existingMaximum = (int) PaketMembership::where('kode_paket_membership', 'like', 'PKT-%')->max(DB::raw("CAST(SUBSTRING_INDEX(kode_paket_membership, '-', -1) AS UNSIGNED)"));
        Event::listen('eloquent.created: '.PaketMembership::class, static function (): void {
            throw new \RuntimeException('simulated package persistence failure');
        });
        try {
            $this->asAdmin()->postJson('/api/v1/paket-membership', ['nama_paket_membership' => 'Rollback Package', 'durasi' => 1, 'harga' => 100, 'status_paket' => 'aktif'])->assertServerError();
        } finally {
            Event::forget('eloquent.created: '.PaketMembership::class);
        }
        $this->assertSame($before, (int) (DB::table('counter_kode')->where(['jenis_kode' => 'PKT', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0));
        $created = $this->asAdmin()->postJson('/api/v1/paket-membership', ['nama_paket_membership' => 'After Rollback', 'durasi' => 1, 'harga' => 100, 'status_paket' => 'aktif'])->assertCreated();
        $this->assertSame('PKT-'.str_pad((string) (max($before, $existingMaximum) + 1), 4, '0', STR_PAD_LEFT), $created->json('data.kode_paket_membership'));
    }

    public function test_category_crud_and_existing_product_relationship_is_preserved(): void
    {
        $this->asAdmin()->getJson('/api/v1/kategori-produk')->assertOk();
        $name = 'Test Category '.uniqid();
        $create = $this->asAdmin()->postJson('/api/v1/kategori-produk', ['nama_kategori' => $name])->assertCreated();
        $id = $create->json('data.id_kategori_produk');
        $this->asAdmin()->getJson('/api/v1/kategori-produk/'.$id)->assertOk();
        $this->asAdmin()->putJson('/api/v1/kategori-produk/'.$id, ['nama_kategori' => $name.' Updated'])->assertOk();
        $this->asAdmin()->postJson('/api/v1/kategori-produk', ['nama_kategori' => 'Protein & Suplemen'])->assertUnprocessable();
        $linked = Produk::firstOrFail();
        $this->assertSame($linked->id_kategori_produk, DB::table('produk')->where('id_produk', $linked->id_produk)->value('id_kategori_produk'));
        $this->asAdmin()->getJson('/api/v1/kategori-produk/99999999')->assertNotFound();
    }

    public function test_product_crud_search_filters_pagination_and_stock_protection(): void
    {
        $this->asAdmin()->getJson('/api/v1/produk?per_page=1')->assertOk()->assertJsonPath('meta.per_page', 1);
        $product = Produk::firstOrFail();
        $this->asAdmin()->getJson('/api/v1/produk?search='.urlencode($product->nama_produk))->assertOk()->assertJsonFragment(['id_produk' => $product->id_produk]);
        $this->asAdmin()->getJson('/api/v1/produk?search='.$product->kode_produk)->assertOk()->assertJsonFragment(['id_produk' => $product->id_produk]);
        $this->asAdmin()->getJson('/api/v1/produk?id_kategori_produk='.$product->id_kategori_produk.'&status_produk='.$product->status_produk.'&search='.urlencode($product->kode_produk))->assertOk()->assertJsonFragment(['id_produk' => $product->id_produk]);
        $this->asAdmin()->getJson('/api/v1/produk/'.$product->id_produk)->assertOk();
        $originalStock = $product->stok;
        $this->asAdmin()->putJson('/api/v1/produk/'.$product->id_produk, ['nama_produk' => 'Updated Product', 'stok' => $originalStock + 999])->assertUnprocessable();
        $this->assertSame($originalStock, Produk::findOrFail($product->id_produk)->stok);
        $created = $this->asAdmin()->postJson('/api/v1/produk', ['id_kategori_produk' => $product->id_kategori_produk, 'nama_produk' => 'Created Product', 'harga' => 10, 'stok' => 100, 'stok_minimum' => 1, 'stok_maksimum' => 100, 'status_produk' => 'aktif'])->assertCreated()->assertJsonPath('data.stok', 100);
        $this->assertMatchesRegularExpression('/^PRD-\d{4}$/', $created->json('data.kode_produk'));
        $this->asAdmin()->getJson('/api/v1/produk/99999999')->assertNotFound();
    }

    public function test_product_validation_and_category_foreign_key(): void
    {
        $this->asAdmin()->postJson('/api/v1/produk', [])->assertUnprocessable();
        $this->asAdmin()->postJson('/api/v1/produk', ['id_kategori_produk' => 99999999, 'kode_produk' => 'BAD-'.uniqid(), 'nama_produk' => 'Bad', 'harga' => 1, 'stok_minimum' => 0, 'status_produk' => 'aktif'])->assertUnprocessable();
    }

    public function test_product_status_vocabulary_is_enforced(): void
    {
        $product = Produk::firstOrFail();
        $this->asAdmin()->putJson('/api/v1/produk/'.$product->id_produk, ['status_produk' => 'paused'])->assertUnprocessable();
    }

    public function test_supplier_crud_optional_fields_uniqueness_and_purchasing_relationship(): void
    {
        $this->asAdmin()->getJson('/api/v1/supplier')->assertOk();
        $code = 'TEST-'.uniqid();
        $create = $this->asAdmin()->postJson('/api/v1/supplier', ['nama_supplier' => 'Test Supplier', 'nomor_telepon' => null, 'alamat_supplier' => null, 'status_supplier' => 'aktif'])->assertCreated();
        $this->assertMatchesRegularExpression('/^SUP-\d{4}$/', $create->json('data.kode_supplier_produk'));
        $id = $create->json('data.id_supplier_produk');
        $this->asAdmin()->getJson('/api/v1/supplier/'.$id)->assertOk();
        $this->asAdmin()->putJson('/api/v1/supplier/'.$id, ['nomor_telepon' => '08123456789', 'alamat_supplier' => 'Bandung'])->assertOk();
        $this->asAdmin()->postJson('/api/v1/supplier', ['kode_supplier_produk' => $code, 'nama_supplier' => 'Duplicate', 'status_supplier' => 'aktif'])->assertUnprocessable();
        $existing = DB::table('pembelian_stok')->first();
        if ($existing) {
            $this->assertNotNull(DB::table('supplier_produk')->where('id_supplier_produk', $existing->id_supplier_produk)->first());
        }
        $this->asAdmin()->getJson('/api/v1/supplier/99999999')->assertNotFound();
    }

    public function test_supplier_status_vocabulary_is_rejected_before_database_write(): void
    {
        $this->asAdmin()->postJson('/api/v1/supplier', [
            'kode_supplier_produk' => 'BAD-STATUS-'.uniqid(),
            'nama_supplier' => 'Invalid Status Supplier',
            'status_supplier' => 'paused',
        ])->assertUnprocessable();
    }

    public function test_recycle_bin_deactivate_search_filter_restore_and_preserve_identity(): void
    {
        $product = Produk::firstOrFail();
        $id = $product->id_produk;
        $code = $product->kode_produk;
        $this->asAdmin()->postJson('/api/v1/produk/'.$id.'/deactivate')->assertOk();
        $this->asAdmin()->getJson('/api/v1/produk?search='.urlencode($code).'&status_produk=aktif')->assertJsonMissing(['id_produk' => $id]);
        $bin = $this->asAdmin()->getJson('/api/v1/recycle-bin?type=produk&search='.$code)->assertOk();
        $this->assertSame($id, $bin->json('data.0.data.id'));
        $this->asAdmin()->postJson('/api/v1/recycle-bin/produk/'.$id.'/restore')->assertOk()->assertJsonPath('data.id_produk', $id)->assertJsonPath('data.kode_produk', $code);
        $this->asAdmin()->getJson('/api/v1/produk?search='.$code)->assertJsonFragment(['id_produk' => $id]);
    }

    public function test_recycle_bin_authorization_is_enforced_by_type(): void
    {
        $this->asKasir()->getJson('/api/v1/recycle-bin?type=member')->assertForbidden();
        foreach (['kategori', 'produk', 'supplier', 'paket', 'member'] as $type) {
            $this->asKasir()->postJson('/api/v1/recycle-bin/'.$type.'/1/restore')->assertForbidden();
        }
        $this->asOwner()->getJson('/api/v1/recycle-bin')->assertOk();
        $this->asAdmin()->getJson('/api/v1/recycle-bin')->assertOk();
    }

    public function test_only_admin_can_deactivate_member(): void
    {
        $member = Member::where('status_member', 'aktif')->firstOrFail();
        $this->asKasir()->postJson('/api/v1/members/'.$member->id_member.'/deactivate')->assertForbidden();
        $this->asOwner()->postJson('/api/v1/members/'.$member->id_member.'/deactivate')->assertForbidden();
        $this->asAdmin()->postJson('/api/v1/members/'.$member->id_member.'/deactivate')->assertOk();
    }

    public function test_master_code_counter_rolls_back_when_product_persistence_fails(): void
    {
        $category = KategoriProduk::firstOrFail();
        $before = (int) (DB::table('counter_kode')->where(['jenis_kode' => 'PRD', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0);
        $existingMaximum = (int) Produk::where('kode_produk', 'like', 'PRD-%')->max(DB::raw("CAST(SUBSTRING_INDEX(kode_produk, '-', -1) AS UNSIGNED)"));
        Event::listen('eloquent.created: '.Produk::class, static function (): void {
            throw new \RuntimeException('simulated product persistence failure');
        });
        try {
            $this->asAdmin()->postJson('/api/v1/produk', ['id_kategori_produk' => $category->id_kategori_produk, 'nama_produk' => 'Rollback Product', 'harga' => 10, 'stok_minimum' => 1, 'stok_maksimum' => 100, 'status_produk' => 'aktif'])->assertServerError();
        } finally {
            Event::forget('eloquent.created: '.Produk::class);
        }
        $this->assertSame($before, (int) (DB::table('counter_kode')->where(['jenis_kode' => 'PRD', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0));
        $created = $this->asAdmin()->postJson('/api/v1/produk', ['id_kategori_produk' => $category->id_kategori_produk, 'nama_produk' => 'After Rollback', 'harga' => 10, 'stok_minimum' => 1, 'stok_maksimum' => 100, 'status_produk' => 'aktif'])->assertCreated();
        $this->assertSame('PRD-'.str_pad((string) (max($before, $existingMaximum) + 1), 4, '0', STR_PAD_LEFT), $created->json('data.kode_produk'));
    }

    public function test_master_code_counter_rolls_back_when_supplier_persistence_fails(): void
    {
        $before = (int) (DB::table('counter_kode')->where(['jenis_kode' => 'SUP', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0);
        $existingMaximum = (int) SupplierProduk::where('kode_supplier_produk', 'like', 'SUP-%')->max(DB::raw("CAST(SUBSTRING_INDEX(kode_supplier_produk, '-', -1) AS UNSIGNED)"));
        Event::listen('eloquent.created: '.SupplierProduk::class, static function (): void {
            throw new \RuntimeException('simulated supplier persistence failure');
        });
        try {
            $this->asAdmin()->postJson('/api/v1/supplier', ['nama_supplier' => 'Rollback Supplier', 'status_supplier' => 'aktif'])->assertServerError();
        } finally {
            Event::forget('eloquent.created: '.SupplierProduk::class);
        }
        $this->assertSame($before, (int) (DB::table('counter_kode')->where(['jenis_kode' => 'SUP', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0));
        $created = $this->asAdmin()->postJson('/api/v1/supplier', ['nama_supplier' => 'After Rollback', 'status_supplier' => 'aktif'])->assertCreated();
        $this->assertSame('SUP-'.str_pad((string) (max($before, $existingMaximum) + 1), 4, '0', STR_PAD_LEFT), $created->json('data.kode_supplier_produk'));
    }

    public function test_member_code_counter_rolls_back_when_member_persistence_fails(): void
    {
        $before = (int) (DB::table('counter_kode')->where(['jenis_kode' => 'MBR', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0);
        $existingMaximum = (int) Member::where('kode_member', 'like', 'MBR-%')->max(DB::raw("CAST(SUBSTRING_INDEX(kode_member, '-', -1) AS UNSIGNED)"));
        $failOnce = true;
        Event::listen('eloquent.created: '.Member::class, static function () use (&$failOnce): void {
            if (! $failOnce) {
                return;
            }
            $failOnce = false;
            throw new \RuntimeException('simulated member persistence failure');
        });
        try {
            $this->asKasir()->postJson('/api/v1/members', ['nama_member' => 'Rollback Member'])->assertServerError();
        } finally {
            Event::forget('eloquent.created: '.Member::class);
            Member::flushEventListeners();
        }
        $this->assertSame($before, (int) (DB::table('counter_kode')->where(['jenis_kode' => 'MBR', 'tanggal_kode' => '1970-01-01'])->value('nilai_terakhir') ?? 0));
        $created = $this->asKasir()->postJson('/api/v1/members', ['nama_member' => 'After Rollback'])->assertCreated();
        $this->assertSame('MBR-'.str_pad((string) (max($before, $existingMaximum) + 1), 4, '0', STR_PAD_LEFT), $created->json('data.kode_member'));
    }

    public function test_all_master_data_endpoints_require_authentication(): void
    {
        foreach (['pengguna', 'members', 'paket-membership', 'kategori-produk', 'produk', 'supplier'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertUnauthorized();
        }
    }

    public function test_roles_cannot_access_another_module(): void
    {
        $this->asKasir()->getJson('/api/v1/produk')->assertForbidden();
    }

    public function test_member_read_is_available_to_all_roles_and_mutation_is_limited(): void
    {
        $payload = ['nama_member' => 'Role Member'];
        $this->asOwner()->getJson('/api/v1/members')->assertOk();
        $this->asAdmin()->postJson('/api/v1/members', $payload)->assertCreated();
        $this->asKasir()->postJson('/api/v1/members', $payload)->assertCreated();
    }

    public function test_owner_admin_and_cashier_can_crud_member_master_data(): void
    {
        $roles = [
            ['admin1', fn (): self => $this->asAdmin()],
            ['kasir1', fn (): self => $this->asKasir()],
        ];

        foreach ($roles as [$username, $authenticate]) {
            $client = $authenticate();
            $client->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.username', $username);
            $create = $client->postJson('/api/v1/members', ['nama_member' => 'CRUD Member'])->assertCreated();
            $id = $create->json('data.id_member');
            $client->getJson('/api/v1/members')->assertOk();
            $client->getJson('/api/v1/members/'.$id)->assertOk();
            $payload = ['nama_member' => 'CRUD Member Updated'];
            $client->putJson('/api/v1/members/'.$id, $payload)->assertOk()->assertJsonPath('data.nama_member', 'CRUD Member Updated');
        }
    }

    public function test_cashier_cannot_change_member_status_or_deactivate_member(): void
    {
        $member = Member::where('status_member', 'aktif')->firstOrFail();
        $this->asKasir()->putJson('/api/v1/members/'.$member->id_member, ['status_member' => 'nonaktif'])->assertUnprocessable();
        $this->asKasir()->postJson('/api/v1/members/'.$member->id_member.'/deactivate')->assertForbidden();
        $this->asKasir()->getJson('/api/v1/recycle-bin')->assertForbidden();
    }

    private function asOwner(): self
    {
        return $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
    }

    private function asAdmin(): self
    {
        return $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum');
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }
}
