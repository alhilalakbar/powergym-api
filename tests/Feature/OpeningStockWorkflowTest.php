<?php

namespace Tests\Feature;

use App\Models\{DetailStokAwal, Pengguna, Produk, StokAwal};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OpeningStockWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private Pengguna $admin;
    private Pengguna $owner;
    private Pengguna $kasir;
    private Produk $product;
    private Produk $inactiveProduct;

    protected function setUp(): void
    {
        parent::setUp();
        $roles = DB::table('role')->pluck('id_role', 'nama_role');
        $this->admin = Pengguna::create(['id_role' => $roles['Admin'], 'username' => 'opening-admin-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'Opening Admin', 'email' => null]);
        $this->owner = Pengguna::create(['id_role' => $roles['Owner'], 'username' => 'opening-owner-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'Opening Owner', 'email' => null]);
        $this->kasir = Pengguna::create(['id_role' => $roles['Kasir'], 'username' => 'opening-kasir-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'Opening Kasir', 'email' => null]);
        $categoryId = DB::table('kategori_produk')->value('id_kategori_produk');
        $this->product = Produk::create(['id_kategori_produk' => $categoryId, 'kode_produk' => 'OPEN-'.uniqid(), 'nama_produk' => 'Opening Product', 'harga' => 1000, 'stok' => 7, 'stok_minimum' => 0, 'status_produk' => 'aktif']);
        $this->inactiveProduct = Produk::create(['id_kategori_produk' => $categoryId, 'kode_produk' => 'OPEN-INACTIVE-'.uniqid(), 'nama_produk' => 'Inactive Opening Product', 'harga' => 1000, 'stok' => 0, 'stok_minimum' => 0, 'status_produk' => 'nonaktif']);
    }

    public function test_admin_can_create_update_delete_draft_without_changing_stock(): void
    {
        $before = $this->product->fresh()->stok;
        $draft = $this->asAdmin()->postJson('/api/v1/stok-awal', $this->payload(4))->assertCreated()->json('data');
        $this->assertSame('draft', $draft['status_stok_awal']);
        $this->assertSame($before, $this->product->fresh()->stok);
        $this->assertSame(0, (int) DetailStokAwal::where('id_stok_awal', $draft['id_stok_awal'])->value('qty_tersisa'));

        $this->asAdmin()->putJson('/api/v1/stok-awal/'.$draft['id_stok_awal'], $this->payload(5))->assertOk();
        $this->assertSame($before, $this->product->fresh()->stok);
        $this->assertSame(0, (int) DetailStokAwal::where('id_stok_awal', $draft['id_stok_awal'])->value('qty_tersisa'));
        $this->asAdmin()->deleteJson('/api/v1/stok-awal/'.$draft['id_stok_awal'])->assertOk();
        $this->assertDatabaseMissing('stok_awal', ['id_stok_awal' => $draft['id_stok_awal']]);
        $this->assertSame($before, $this->product->fresh()->stok);
    }

    public function test_posting_activates_batch_updates_stock_and_is_terminal(): void
    {
        $before = $this->product->fresh()->stok;
        $draft = $this->asAdmin()->postJson('/api/v1/stok-awal', $this->payload(4, 12.5))->assertCreated()->json('data');
        $posted = $this->asAdmin()->postJson('/api/v1/stok-awal/'.$draft['id_stok_awal'].'/post')->assertOk()->json('data');
        $this->assertSame('posted', $posted['status_stok_awal']);
        $this->assertSame($before + 4, $this->product->fresh()->stok);
        $this->assertDatabaseHas('detail_stok_awal', ['id_stok_awal' => $draft['id_stok_awal'], 'qty_tersisa' => 4]);
        $this->asAdmin()->postJson('/api/v1/stok-awal/'.$draft['id_stok_awal'].'/post')->assertConflict();
        $this->asAdmin()->putJson('/api/v1/stok-awal/'.$draft['id_stok_awal'], $this->payload(9))->assertConflict();
        $this->asAdmin()->deleteJson('/api/v1/stok-awal/'.$draft['id_stok_awal'])->assertConflict();
        $this->assertSame($before + 4, $this->product->fresh()->stok);
    }

    public function test_owner_reads_kasir_is_forbidden_and_second_document_is_rejected(): void
    {
        $draft = $this->asAdmin()->postJson('/api/v1/stok-awal', $this->payload(1))->assertCreated()->json('data');
        $this->asOwner()->getJson('/api/v1/stok-awal')->assertOk();
        $this->asOwner()->getJson('/api/v1/stok-awal/'.$draft['id_stok_awal'])->assertOk();
        $this->asOwner()->postJson('/api/v1/stok-awal', $this->payload(1))->assertForbidden();
        $this->asKasir()->getJson('/api/v1/stok-awal')->assertForbidden();
        $this->asAdmin()->postJson('/api/v1/stok-awal', $this->payload(1))->assertConflict();
    }

    public function test_validation_search_pagination_and_detail_are_enforced(): void
    {
        $this->asAdmin()->postJson('/api/v1/stok-awal', ['details' => [$this->detail(), $this->detail($this->inactiveProduct->id_produk)]])->assertConflict();
        $duplicate = ['details' => [$this->detail(), $this->detail()]];
        $this->asAdmin()->postJson('/api/v1/stok-awal', $duplicate)->assertUnprocessable();
        $draft = $this->asAdmin()->postJson('/api/v1/stok-awal', $this->payload(2))->assertCreated()->json('data');
        $this->asOwner()->getJson('/api/v1/stok-awal?search='.urlencode($draft['kode_stok_awal']).'&page=1&per_page=1')->assertOk()->assertJsonPath('meta.current_page', 1)->assertJsonPath('data.0.id_stok_awal', $draft['id_stok_awal']);
        $this->asOwner()->getJson('/api/v1/stok-awal/'.$draft['id_stok_awal'])->assertOk()->assertJsonPath('data.details.0.id_produk', $this->product->id_produk);
    }

    public function test_failed_posting_rolls_back_status_stock_and_batch(): void
    {
        $before = $this->product->fresh()->stok;
        $this->inactiveProduct->update(['status_produk' => 'aktif']);
        $draft = $this->asAdmin()->postJson('/api/v1/stok-awal', ['details' => [$this->detail($this->product->id_produk, 3), $this->detail($this->inactiveProduct->id_produk, 2)]])->assertCreated()->json('data');
        $draftRow = StokAwal::findOrFail($draft['id_stok_awal']);
        $this->inactiveProduct->update(['status_produk' => 'nonaktif']);
        $this->asAdmin()->postJson('/api/v1/stok-awal/'.$draft['id_stok_awal'].'/post')->assertConflict();
        $this->assertSame('draft', $draftRow->fresh()->status_stok_awal);
        $this->assertSame($before, $this->product->fresh()->stok);
        $this->assertSame(0, (int) DetailStokAwal::where('id_stok_awal', $draft['id_stok_awal'])->value('qty_tersisa'));
    }

    private function payload(int $quantity, float $cost = 10): array { return ['catatan' => 'Opening audit fixture', 'details' => [$this->detail($this->product->id_produk, $quantity, $cost)]]; }
    private function detail(?int $productId = null, int $quantity = 2, float $cost = 10): array { return ['id_produk' => $productId ?? $this->product->id_produk, 'jumlah' => $quantity, 'harga_perolehan_satuan' => $cost]; }
    private function asAdmin(): self { return $this->actingAs($this->admin, 'sanctum'); }
    private function asOwner(): self { return $this->actingAs($this->owner, 'sanctum'); }
    private function asKasir(): self { return $this->actingAs($this->kasir, 'sanctum'); }
}
