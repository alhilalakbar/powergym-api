<?php

namespace Tests\Unit;

use App\Exceptions\PaymentConflictException;
use App\Models\DetailPermintaanPembelian;
use App\Models\Pengguna;
use App\Models\PermintaanPembelian;
use App\Models\Produk;
use App\Services\PurchaseRequestDocumentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PurchaseRequestDocumentServiceTest extends TestCase
{
    use DatabaseTransactions;

    private Pengguna $admin;

    private Pengguna $owner;

    private Produk $product;

    protected function setUp(): void
    {
        parent::setUp();

        $roles = DB::table('role')->pluck('id_role', 'nama_role');
        $this->admin = Pengguna::firstOrCreate(
            ['username' => 'document-admin'],
            [
                'id_role' => $roles['Admin'],
                'password' => Hash::make('password'),
                'nama_lengkap' => 'Admin Dokumen',
                'email' => null,
            ],
        );
        $this->owner = Pengguna::firstOrCreate(
            ['username' => 'document-owner'],
            [
                'id_role' => $roles['Owner'],
                'password' => Hash::make('password'),
                'nama_lengkap' => 'Owner Dokumen',
                'email' => null,
            ],
        );
        $this->product = Produk::firstOrCreate(
            ['kode_produk' => 'DOC-001'],
            [
                'id_kategori_produk' => DB::table('kategori_produk')->value('id_kategori_produk'),
                'nama_produk' => 'Produk Dokumen',
                'harga' => 1000,
                'stok' => 0,
                'stok_minimum' => 0,
                'stok_maksimum' => 100,
                'status_produk' => 'aktif',
            ],
        );
    }

    public function test_request_document_data_uses_latest_request_data_for_pending_approved_and_rejected(): void
    {
        $service = app(PurchaseRequestDocumentService::class);
        $request = $this->makeRequest('pending', 5, null);

        $pending = $service->requestData($request);
        $this->assertSame('Menunggu Keputusan Owner', $pending['statusLabel']);
        $this->assertSame('Admin Dokumen', $pending['applicant']);
        $this->assertSame('Catatan Admin', $pending['note']);

        $request->update([
            'status_permintaan' => 'disetujui',
            'id_penyetuju' => $this->owner->id_pengguna,
            'tanggal_persetujuan' => now('Asia/Jakarta'),
        ]);
        $this->assertSame('Disetujui', $service->requestData($request)['statusLabel']);

        $request->update(['status_permintaan' => 'ditolak']);
        $this->assertSame('Ditolak', $service->requestData($request)['statusLabel']);
    }

    public function test_approval_document_data_calculates_full_partial_and_rejected_labels(): void
    {
        $service = app(PurchaseRequestDocumentService::class);

        $full = $this->makeRequest('disetujui', 5, 5);
        $full->update([
            'id_penyetuju' => $this->owner->id_pengguna,
            'tanggal_persetujuan' => now('Asia/Jakarta'),
            'catatan_persetujuan' => 'Setujui penuh',
        ]);
        $fullData = $service->approvalData($full);
        $this->assertSame('Disetujui', $fullData['approvalStatus']);
        $this->assertSame('Disetujui', $fullData['details'][0]['decisionLabel']);
        $this->assertSame('Catatan Admin', $fullData['requestNote']);
        $this->assertSame('Setujui penuh', $fullData['approvalNote']);

        $partial = $this->makeRequest('disetujui', 5, 2);
        $partial->update([
            'id_penyetuju' => $this->owner->id_pengguna,
            'tanggal_persetujuan' => now('Asia/Jakarta'),
        ]);
        $partialData = $service->approvalData($partial);
        $this->assertSame('Disetujui Sebagian', $partialData['approvalStatus']);
        $this->assertSame('Disetujui Sebagian', $partialData['details'][0]['decisionLabel']);

        $rejected = $this->makeRequest('ditolak', 5, 0);
        $rejected->update([
            'id_penyetuju' => $this->owner->id_pengguna,
            'tanggal_persetujuan' => now('Asia/Jakarta'),
        ]);
        $rejectedData = $service->approvalData($rejected);
        $this->assertSame('Ditolak', $rejectedData['approvalStatus']);
        $this->assertSame('Ditolak', $rejectedData['details'][0]['decisionLabel']);
    }

    public function test_approval_document_rejects_pending_request(): void
    {
        $this->expectException(PaymentConflictException::class);
        app(PurchaseRequestDocumentService::class)->approvalData(
            $this->makeRequest('pending', 2, null),
        );
    }

    public function test_approval_document_rejects_missing_decision_metadata(): void
    {
        $request = $this->makeRequest('disetujui', 2, 2);

        $this->expectException(PaymentConflictException::class);
        app(PurchaseRequestDocumentService::class)->approvalData($request);
    }

    public function test_pdf_generators_return_a4_pdf_bytes_and_support_legacy_null_approval_note(): void
    {
        $service = app(PurchaseRequestDocumentService::class);
        $request = $this->makeRequest('pending', 3, null);

        $requestPdf = $service->requestPdf($request)->output();
        $this->assertStringStartsWith('%PDF-', $requestPdf);

        $request->update([
            'status_permintaan' => 'disetujui',
            'id_penyetuju' => $this->owner->id_pengguna,
            'tanggal_persetujuan' => now('Asia/Jakarta'),
            'catatan_persetujuan' => null,
        ]);
        $approvalPdf = $service->approvalPdf($request)->output();
        $this->assertStringStartsWith('%PDF-', $approvalPdf);
        $this->assertNull($service->approvalData($request)['approvalNote']);
    }

    private function makeRequest(string $status, int $requested, ?int $approved): PermintaanPembelian
    {
        $request = PermintaanPembelian::create([
            'id_pengaju' => $this->admin->id_pengguna,
            'kode_permintaan' => 'DOC-'.uniqid(),
            'tanggal_permintaan' => now('Asia/Jakarta'),
            'status_permintaan' => $status,
            'alasan' => 'Kebutuhan stok',
            'catatan' => 'Catatan Admin',
        ]);
        DetailPermintaanPembelian::create([
            'id_permintaan' => $request->id_permintaan,
            'id_produk' => $this->product->id_produk,
            'jumlah_diminta' => $requested,
            'jumlah_disetujui' => $approved,
        ]);

        return $request;
    }
}
