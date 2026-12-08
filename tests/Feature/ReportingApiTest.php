<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Visit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ReportingApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_reporting_endpoints_require_authentication_and_owner_role(): void
    {
        foreach ($this->reportPaths() as $path) {
            $this->app['auth']->forgetGuards();
            $this->getJson($path)->assertUnauthorized();
            $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
                ->getJson($path)
                ->assertForbidden();
        }
    }

    public function test_owner_can_read_reporting_endpoints_with_standard_envelope(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $requests = [
            ['/api/v1/reports/summary', 'data.total_revenue'],
            ['/api/v1/reports/trends?period=custom&start=2026-11-01&end=2026-11-01', 'data'],
            ['/api/v1/reports/comparison?period=daily&start=2026-11-01&end=2026-11-01', 'data.direction'],
            ['/api/v1/reports/products?limit=5', 'data'],
            ['/api/v1/reports/payment-methods', 'data.product'],
            ['/api/v1/reports/transactions?category=product&per_page=10', 'data'],
        ];

        foreach ($requests as [$path, $jsonPath]) {
            $this->actingAs($owner, 'sanctum')
                ->getJson($path)
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('errors', null)
                ->assertJsonStructure(['success', 'message', 'data', 'errors', 'meta']);
        }
    }

    public function test_reporting_requests_reject_invalid_period_and_category_parameters(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/summary?start=2026-11-02&end=2026-11-01')->assertUnprocessable();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/trends?period=custom&start=2026-11-01')->assertUnprocessable();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/comparison?period=weekly&start=2026-11-01&end=2026-11-01')->assertUnprocessable();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?category=unknown')->assertUnprocessable();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/transactions?category=product&per_page=15')->assertUnprocessable();
    }

    public function test_product_analysis_supports_server_side_pagination(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/products?page=1&per_page=20');

        $response->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total', 'last_page']])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 20);
    }

    public function test_transaction_reports_serialize_all_supported_categories(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        foreach (['product', 'membership', 'visit'] as $category) {
            $response = $this->actingAs($owner, 'sanctum')
                ->getJson('/api/v1/reports/transactions?category='.$category.'&per_page=20');

            $response->assertOk()
                ->assertJsonStructure([
                    'success',
                    'data',
                    'meta' => ['current_page', 'per_page', 'total', 'last_page'],
                ]);
        }
    }

    public function test_visit_transaction_report_includes_successful_payment_timestamp_throughout_the_day(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $visit = Visit::create([
            'id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'),
            'kode_visit' => 'VIS-REPORT-'.uniqid(),
            'tanggal_kunjungan' => '2026-11-13 18:22:45',
            'biaya_masuk' => 10000,
            'metode_pembayaran' => 'tunai',
            'status_pembayaran' => 'berhasil',
            'waktu_pembayaran_berhasil' => '2026-11-13 18:22:45',
        ]);

        $this->assertSame('2026-11-13 18:22:45', $visit->getRawOriginal('waktu_pembayaran_berhasil'));

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/transactions?category=visit&start=2026-11-13&end=2026-11-13&status=semua')
            ->assertOk()
            ->assertJsonPath('data.0.code', $visit->kode_visit)
            ->assertJsonPath('data.0.status', 'berhasil');
    }

    /** @return array<int, string> */
    private function reportPaths(): array
    {
        return [
            '/api/v1/reports/summary',
            '/api/v1/reports/trends?period=custom&start=2026-11-01&end=2026-11-01',
            '/api/v1/reports/comparison?period=daily&start=2026-11-01&end=2026-11-01',
            '/api/v1/reports/products',
            '/api/v1/reports/payment-methods',
            '/api/v1/reports/transactions?category=product',
        ];
    }
}
