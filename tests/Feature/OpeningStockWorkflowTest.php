<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OpeningStockWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_opening_stock_workflow_is_not_exposed_in_simplified_api(): void
    {
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/stok-awal')->assertNotFound();
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/stok-awal', [])->assertNotFound();
    }
}
