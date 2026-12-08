<?php

namespace Tests\Feature;

use App\Exports\ModuleReportExcelExport;
use App\Models\Member;
use App\Models\MemberCheckin;
use App\Models\Pengguna;
use App\Models\RfidCard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportModulesApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_module_reports_are_owner_only(): void
    {
        foreach (['membership', 'checkins', 'inventory'] as $module) {
            $this->app['auth']->forgetGuards();
            $this->getJson('/api/v1/reports/'.$module)->assertUnauthorized();
            $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
                ->getJson('/api/v1/reports/'.$module)
                ->assertForbidden();
        }
    }

    public function test_owner_can_read_membership_and_inventory_summaries(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/membership?start=2026-11-01&end=2026-11-30')
            ->assertOk()
            ->assertJsonStructure(['data' => ['period', 'summary', 'distribution', 'transactions'], 'meta' => ['current_page', 'last_page']]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/reports/inventory?page=1&per_page=10')
            ->assertOk()
            ->assertJsonStructure(['data' => ['summary', 'snapshot', 'data'], 'meta' => ['current_page', 'last_page']])
            ->assertJsonPath('data.snapshot', true);
    }

    public function test_checkin_summary_filters_unique_members_and_paginates(): void
    {
        $member = Member::firstOrFail();
        $card = RfidCard::where('id_member', $member->id_member)->first();
        if ($card === null) {
            $card = RfidCard::create([
                'id_member' => $member->id_member,
                'uuid_kartu' => 'REPORT-CARD-'.uniqid(),
                'tanggal_terbit' => '2026-11-01 08:00:00',
                'status_kartu' => 'aktif',
            ]);
        }
        $operator = Pengguna::where('username', 'kasir1')->firstOrFail();
        foreach (['2026-11-10 08:00:00', '2026-11-10 09:00:00'] as $index => $timestamp) {
            MemberCheckin::create([
                'id_pengguna' => $operator->id_pengguna,
                'id_member' => $member->id_member,
                'id_rfid_cards' => $card->id_rfid_cards,
                'kode_member_checkins' => 'CHK-REPORT-'.uniqid('', true).$index,
                'tanggal_checkin' => $timestamp,
            ]);
        }
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $response = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/reports/checkins?start=2026-11-10&end=2026-11-10&id_member='.$member->id_member.'&id_pengguna='.$operator->id_pengguna.'&id_rfid_cards='.$card->id_rfid_cards.'&per_page=10');
        $response->assertOk()
            ->assertJsonPath('data.summary.total_checkins', 2)
            ->assertJsonPath('data.summary.unique_members', 1)
            ->assertJsonPath('data.daily.0.total', 2)
            ->assertJsonPath('data.busy_hours.0.hour', 8)
            ->assertJsonPath('data.top_members.0.total', 2)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_new_module_exports_are_downloadable_and_xlsx_contains_expected_sheet(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        foreach (['membership', 'checkins', 'inventory'] as $module) {
            $this->actingAs($owner, 'sanctum')
                ->get('/api/v1/reports/'.$module.'/export/pdf')
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
            $response = $this->actingAs($owner, 'sanctum')
                ->get('/api/v1/reports/'.$module.'/export/xlsx');
            $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $raw = Excel::raw(match ($module) {
                'membership' => new ModuleReportExcelExport('Membership', [], []),
                'checkins' => new ModuleReportExcelExport('Check-in Member', [], []),
                default => new ModuleReportExcelExport('Persediaan', [], []),
            }, \Maatwebsite\Excel\Excel::XLSX);
            $path = tempnam(sys_get_temp_dir(), 'module-report-').'.xlsx';
            file_put_contents($path, $raw);
            $spreadsheet = IOFactory::load($path);
            $this->assertSame(1, $spreadsheet->getSheetCount());
            @unlink($path);
        }
    }
}
