<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Produk;
use App\Services\LowStockNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LowStockNotificationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_threshold_transition_recovery_and_new_cycle_are_deduplicated(): void
    {
        Queue::fake();
        $admin = $this->user('low-stock-admin', 'Admin');
        $product = $this->product(10, 10);
        $service = app(LowStockNotificationService::class);

        DB::transaction(fn () => $service->evaluate($product->fresh()));
        $this->assertDatabaseHas('notifications', ['id_pengguna' => $admin->id_pengguna, 'entity_id' => $product->id_produk]);
        $recipientCount = DB::table('pengguna as p')->join('role as r', 'r.id_role', '=', 'p.id_role')->where('r.nama_role', 'Admin')->count();
        $this->assertSame($recipientCount, DB::table('notifications')->where('entity_id', $product->id_produk)->count());

        $product->update(['stok' => 9]);
        DB::transaction(fn () => $service->evaluate($product->fresh()));
        $this->assertSame($recipientCount, DB::table('notifications')->where('entity_id', $product->id_produk)->count());

        $product->update(['stok' => 11]);
        DB::transaction(fn () => $service->evaluate($product->fresh()));
        $product->update(['stok' => 10]);
        DB::transaction(fn () => $service->evaluate($product->fresh()));
        $this->assertSame($recipientCount * 2, DB::table('notifications')->where('entity_id', $product->id_produk)->count());
    }

    public function test_owner_kasir_and_inactive_product_do_not_receive_low_stock_notifications(): void
    {
        Queue::fake();
        $owner = $this->user('low-stock-owner', 'Owner');
        $kasir = $this->user('low-stock-kasir', 'Kasir');
        $product = $this->product(0, 5, 'nonaktif');

        app(LowStockNotificationService::class)->evaluate($product);

        $this->assertDatabaseMissing('notifications', ['id_pengguna' => $owner->id_pengguna]);
        $this->assertDatabaseMissing('notifications', ['id_pengguna' => $kasir->id_pengguna]);
        $this->assertDatabaseCount('notifications', 0);
    }

    private function user(string $username, string $role): Pengguna
    {
        return Pengguna::create([
            'id_role' => DB::table('role')->where('nama_role', $role)->value('id_role'),
            'username' => $username,
            'password' => Hash::make('password'),
            'nama_lengkap' => $username,
        ]);
    }

    private function product(int $stock, int $minimum, string $status = 'aktif'): Produk
    {
        return Produk::create([
            'id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'),
            'kode_produk' => 'LOW-'.uniqid(),
            'nama_produk' => 'Low Stock Product',
            'harga' => 100,
            'stok' => $stock,
            'stok_minimum' => $minimum,
            'stok_maksimum' => 100,
            'status_produk' => $status,
        ]);
    }
}
