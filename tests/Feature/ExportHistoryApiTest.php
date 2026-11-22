<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\ReportExport;
use App\Services\ReportingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExportHistoryApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_can_view_export_history_with_owner_information(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $export = $this->export($owner, 'pdf');

        $response = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/exports');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $export->id_report_export)
            ->assertJsonPath('data.0.owner.name', $owner->nama_lengkap)
            ->assertJsonPath('data.0.format', 'pdf')
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total', 'last_page']]);
    }

    public function test_admin_and_kasir_cannot_view_export_history(): void
    {
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/reports/exports')->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/reports/exports')->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_view_export_history(): void
    {
        $this->getJson('/api/v1/reports/exports')->assertUnauthorized();
    }

    public function test_history_supports_allowed_pagination_sizes_and_latest_first_order(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $old = $this->export($owner, 'pdf', Carbon::parse('2026-11-03 10:00:00', 'Asia/Jakarta'));
        $new = $this->export($owner, 'xlsx', Carbon::parse('2026-11-04 10:00:00', 'Asia/Jakarta'));

        $response = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/exports?per_page=10');

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 10);

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertTrue(array_search($new->id_report_export, $ids, true) < array_search($old->id_report_export, $ids, true));
    }

    public function test_export_endpoint_records_pdf_and_selected_metadata(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->get('/api/v1/reports/sales/export/pdf?start=2026-11-10&end=2026-11-10&category=sales&sections[]=summary&sections[]=transactions')
            ->assertOk();

        $this->assertDatabaseHas('report_exports', [
            'id_pengguna' => $owner->id_pengguna,
            'format' => 'pdf',
            'periode' => json_encode(['start' => '2026-11-10', 'end' => '2026-11-10']),
            'kategori' => json_encode(['module' => 'legacy', 'value' => 'sales']),
            'bagian_laporan' => json_encode(['summary', 'transactions']),
        ]);
    }

    public function test_export_endpoint_records_xlsx_format(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->get('/api/v1/reports/sales/export/xlsx?start=2026-11-10&end=2026-11-10')
            ->assertOk();

        $this->assertDatabaseHas('report_exports', [
            'id_pengguna' => $owner->id_pengguna,
            'format' => 'xlsx',
        ]);
    }

    public function test_period_category_and_sections_are_cast_to_arrays(): void
    {
        $export = ReportExport::create([
            'id_pengguna' => Pengguna::where('username', 'owner')->value('id_pengguna'),
            'format' => 'pdf',
            'periode' => ['start' => '2026-11-01', 'end' => '2026-11-30'],
            'kategori' => ['value' => 'membership'],
            'bagian_laporan' => ['summary', 'trend'],
        ]);

        $this->assertIsArray($export->periode);
        $this->assertSame(['value' => 'membership'], $export->kategori);
        $this->assertSame(['summary', 'trend'], $export->bagian_laporan);
    }

    public function test_failed_validation_does_not_create_export_history(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->get('/api/v1/reports/sales/export/pdf?start=2026-11-02&end=2026-11-01');

        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_failed_export_generation_does_not_create_export_history(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $this->mock(ReportingService::class, function ($mock): void {
            $mock->shouldReceive('exportData')->once()->andThrow(new \RuntimeException('export failed'));
        });

        $this->actingAs($owner, 'sanctum')
            ->get('/api/v1/reports/sales/export/pdf?start=2026-11-10&end=2026-11-10')
            ->assertServerError();

        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_successful_history_remains_after_download_response_is_created(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->get('/api/v1/reports/sales/export/pdf?start=2030-01-01&end=2030-01-01')
            ->assertOk();

        $this->assertDatabaseCount('report_exports', 1);
        $this->assertFalse(is_dir(storage_path('app/exports')));
    }

    private function export(Pengguna $owner, string $format, ?Carbon $createdAt = null): ReportExport
    {
        return ReportExport::create([
            'id_pengguna' => $owner->id_pengguna,
            'format' => $format,
            'periode' => ['start' => '2026-11-01', 'end' => '2026-11-30'],
            'kategori' => ['value' => 'all'],
            'bagian_laporan' => ['summary'],
            'created_at' => $createdAt ?? now('Asia/Jakarta'),
        ]);
    }
}
