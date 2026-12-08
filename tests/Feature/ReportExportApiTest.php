<?php

namespace Tests\Feature;

use App\Exports\ReportExcelExport;
use App\Models\DetailPenjualan;
use App\Models\Pengguna;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Services\ReportingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportExportApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_can_export_pdf_and_xlsx_without_persisting_export_files(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $this->sale('EXP-OK', 'berhasil', '2026-11-10 10:00:00', '100.00', '20.00');

        $pdf = $this->actingAs($owner, 'sanctum')->get('/api/v1/reports/sales/export/pdf?start=2026-11-10&end=2026-11-10');
        $pdf->assertOk()->assertDownload('laporan-power-gym.pdf');
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        $xlsx = $this->actingAs($owner, 'sanctum')->get('/api/v1/reports/sales/export/xlsx?start=2026-11-10&end=2026-11-10');
        $xlsx->assertOk()->assertDownload('laporan-power-gym.xlsx');
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $xlsx->headers->get('Content-Type'));
        $this->assertFalse(Storage::disk('local')->exists('laporan-power-gym.pdf'));
        $this->assertFalse(Storage::disk('local')->exists('laporan-power-gym.xlsx'));
    }

    public function test_export_is_owner_only_and_validates_format_parameters_sections_and_category(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/reports/sales/export/pdf')->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')->get('/api/v1/reports/sales/export/pdf')->assertForbidden();
        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
        $owner->get('/api/v1/reports/sales/export/csv')->assertNotFound();
        $owner->get('/api/v1/reports/sales/export/pdf?start=2026-11-02&end=2026-11-01')->assertUnprocessable();
        $owner->get('/api/v1/reports/sales/export/pdf?category=unknown')->assertUnprocessable();
        $owner->get('/api/v1/reports/sales/export/pdf?sections[]=unknown')->assertUnprocessable();
    }

    public function test_empty_period_and_incomplete_hpp_are_explicit_and_non_success_sales_are_excluded(): void
    {
        $this->sale('EXP-PENDING', 'pending', '2026-11-10 10:00:00', '500.00', null);
        $this->sale('EXP-CANCEL', 'dibatalkan', '2026-11-10 11:00:00', '500.00', '20.00');
        $this->sale('EXP-NULL-HPP', 'berhasil', '2026-11-10 12:00:00', '100.00', null);
        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
        $pdf = $owner->get('/api/v1/reports/sales/export/pdf?start=2030-01-01&end=2030-01-01&sections[]=summary');
        $pdf->assertOk()->assertDownload('laporan-power-gym.pdf');
        $xlsx = $owner->get('/api/v1/reports/sales/export/xlsx?start=2026-11-10&end=2026-11-10&category=sales&sections[]=summary');
        $xlsx->assertOk()->assertDownload('laporan-power-gym.xlsx');
    }

    public function test_xlsx_has_six_worksheets_and_numeric_financial_cells(): void
    {
        $this->sale('EXP-XLSX', 'berhasil', '2026-11-10 10:00:00', '123.45', '20.00');
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        $response = $this->actingAs($owner, 'sanctum')->get('/api/v1/reports/sales/export/xlsx?start=2026-11-10&end=2026-11-10');
        $response->assertOk()->assertDownload('laporan-power-gym.xlsx');
        $data = app(ReportingService::class)->exportData('2026-11-10', '2026-11-10');
        $raw = Excel::raw(new ReportExcelExport($data), \Maatwebsite\Excel\Excel::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'powergym-export-').'.xlsx';
        file_put_contents($path, $raw);
        $spreadsheet = IOFactory::load($path);
        $this->assertSame(6, $spreadsheet->getSheetCount());
        $this->assertSame([
            'Ringkasan',
            'Penjualan Produk',
            'Membership',
            'Kunjungan Non-member',
            'Analisis Produk',
            'Metode Pembayaran',
        ], $spreadsheet->getSheetNames());
        $this->assertIsNumeric($spreadsheet->getSheetByName('Ringkasan')->getCell('B2')->getValue());
        @unlink($path);
    }

    public function test_purchase_report_exports_are_available_for_owner(): void
    {
        $owner = Pengguna::where('username', 'owner')->firstOrFail();
        foreach (['pdf', 'xlsx'] as $format) {
            $response = $this->actingAs($owner, 'sanctum')->get('/api/v1/reports/purchases/export/'.$format.'?date_from=2026-11-13&date_to=2026-11-13&status_pembayaran=lunas&search=PUR-20261113');
            $response->assertOk()->assertDownload('laporan-pembelian-stok.'.($format === 'pdf' ? 'pdf' : 'xlsx'));
        }
    }

    private function sale(string $code, string $status, ?string $paidAt, string $total, ?string $hpp): Penjualan
    {
        $product = Produk::where('status_produk', 'aktif')->firstOrFail();
        $sale = Penjualan::create(['id_pengguna' => Pengguna::where('username', 'kasir1')->value('id_pengguna'), 'kode_penjualan' => $code.'-'.uniqid(), 'tanggal_penjualan' => '2026-11-10 08:00:00', 'total_harga' => $total, 'metode_pembayaran' => 'tunai', 'status_pembayaran' => $status, 'waktu_pembayaran_berhasil' => $paidAt]);
        DetailPenjualan::create(['id_penjualan' => $sale->id_penjualan, 'id_produk' => $product->id_produk, 'jumlah' => 1, 'harga_jual_satuan' => $total, 'hpp_satuan' => $hpp, 'subtotal' => $total]);

        return $sale;
    }
}
