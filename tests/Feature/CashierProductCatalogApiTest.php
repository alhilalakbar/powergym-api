<?php

namespace Tests\Feature;

use App\Models\KategoriProduk;
use App\Models\Pengguna;
use App\Models\Produk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CashierProductCatalogApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kasir_can_read_active_products_with_picker_fields(): void
    {
        $active = Produk::where('status_produk', 'aktif')->with('kategori')->firstOrFail();

        $response = $this->asKasir()->getJson('/api/v1/cashier/products?per_page=100')
            ->assertOk()
            ->assertJsonStructure([
                'success', 'message', 'data', 'errors', 'meta',
                'data' => [[
                    'id_produk', 'id_kategori_produk', 'kode_produk', 'nama_produk',
                    'harga', 'stok', 'stok_minimum', 'stok_maksimum', 'status_produk',
                    'kategori' => ['id_kategori_produk', 'nama_kategori'],
                ]],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);

        $response->assertJsonFragment([
            'id_produk' => $active->id_produk,
            'kode_produk' => $active->kode_produk,
            'nama_produk' => $active->nama_produk,
            'harga' => (string) $active->harga,
            'stok' => $active->stok,
            'status_produk' => 'aktif',
        ]);
    }

    public function test_catalog_is_active_only_and_supports_search_and_pagination(): void
    {
        $category = KategoriProduk::firstOrFail();
        $active = Produk::create([
            'id_kategori_produk' => $category->id_kategori_produk,
            'kode_produk' => 'PRD-CASHIER-'.uniqid(),
            'nama_produk' => 'Unique Cashier Catalog Product',
            'harga' => 12345,
            'stok' => 0,
            'stok_minimum' => 1,
            'stok_maksimum' => 100,
            'status_produk' => 'aktif',
        ]);
        $inactive = Produk::create([
            'id_kategori_produk' => $category->id_kategori_produk,
            'kode_produk' => 'PRD-CASHIER-INACTIVE-'.uniqid(),
            'nama_produk' => 'Unique Cashier Inactive Product',
            'harga' => 999,
            'stok' => 20,
            'stok_minimum' => 1,
            'stok_maksimum' => 100,
            'status_produk' => 'nonaktif',
        ]);

        $response = $this->asKasir()->getJson(
            '/api/v1/cashier/products?search='.urlencode('Unique Cashier').'&page=1&per_page=1',
        )->assertOk();

        $response->assertJsonFragment(['id_produk' => $active->id_produk]);
        $response->assertJsonMissing(['id_produk' => $inactive->id_produk]);
        $this->assertSame(['aktif'], collect($response->json('data'))->pluck('status_produk')->unique()->values()->all());
        $this->assertSame(1, $response->json('meta.per_page'));
    }

    public function test_catalog_is_kasir_only_and_master_product_endpoint_remains_protected(): void
    {
        $catalog = '/api/v1/cashier/products';

        $this->getJson($catalog)->assertUnauthorized();
        $this->asOwner()->getJson($catalog)->assertForbidden();
        $this->asAdmin()->getJson($catalog)->assertForbidden();
        $this->asKasir()->getJson('/api/v1/produk')->assertForbidden();
        $this->asAdmin()->getJson('/api/v1/produk')->assertOk();
    }

    private function asKasir(): self
    {
        return $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum');
    }

    private function asOwner(): self
    {
        return $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
    }

    private function asAdmin(): self
    {
        return $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum');
    }
}
