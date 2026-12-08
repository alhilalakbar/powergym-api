<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use App\Models\Pengguna;
use App\Models\Penjualan;
use App\Models\Visit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentProofAccessApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_payment_proof_endpoint_requires_authentication_and_owner_role(): void
    {
        $this->fakeStorage('local');
        $sale = $this->saleWithProof();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/reports/payment-proofs/sales/'.$sale->id_penjualan)->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
            ->get('/api/v1/reports/payment-proofs/sales/'.$sale->id_penjualan)
            ->assertForbidden();
        $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum')
            ->get('/api/v1/reports/payment-proofs/sales/'.$sale->id_penjualan)
            ->assertOk();
        $visit = Visit::create(['id_pengguna' => $this->kasirId(), 'kode_visit' => 'VIS-AUTH-'.uniqid(), 'tanggal_kunjungan' => now(), 'biaya_masuk' => 15000, 'metode_pembayaran' => 'qris', 'status_pembayaran' => 'pending']);
        $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum')
            ->get('/api/v1/reports/payment-proofs/visits/'.$visit->id_visit)
            ->assertNotFound();
    }

    public function test_owner_can_stream_sales_and_membership_proofs_from_private_disk(): void
    {
        $this->fakeStorage('local');
        $sale = $this->saleWithProof();
        $membership = $this->membershipWithProof();
        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');

        $salesResponse = $owner->get('/api/v1/reports/payment-proofs/sales/'.$sale->id_penjualan);
        $salesResponse->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame('sales proof', $salesResponse->streamedContent());

        $membershipResponse = $owner->get('/api/v1/reports/payment-proofs/membership/'.$membership->id_pembayaran_membership);
        $membershipResponse->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame('membership proof', $membershipResponse->streamedContent());
        $this->assertStringContainsString('attachment', strtolower($membershipResponse->headers->get('Content-Disposition')));
    }

    public function test_invalid_category_visits_missing_record_null_path_and_missing_file_return_404(): void
    {
        $this->fakeStorage('local');
        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');

        $owner->get('/api/v1/reports/payment-proofs/purchases/1')->assertNotFound();
        $owner->get('/api/v1/reports/payment-proofs/sales/999999')->assertNotFound();

        $nullPath = $this->saleWithProof(false);
        $owner->get('/api/v1/reports/payment-proofs/sales/'.$nullPath->id_penjualan)->assertNotFound();

        $missing = $this->saleWithProof();
        Storage::disk('local')->delete($missing->bukti_pembayaran);
        $owner->get('/api/v1/reports/payment-proofs/sales/'.$missing->id_penjualan)->assertNotFound();

        $visit = Visit::create(['id_pengguna' => $this->kasirId(), 'kode_visit' => 'VIS-PROOF-'.uniqid(), 'tanggal_kunjungan' => now(), 'biaya_masuk' => 15000, 'metode_pembayaran' => 'qris', 'status_pembayaran' => 'pending']);
        $owner->get('/api/v1/reports/payment-proofs/visits/'.$visit->id_visit)->assertNotFound();
    }

    public function test_owner_can_stream_visit_proof_but_kasir_cannot(): void
    {
        $this->fakeStorage('visit_payment_proofs');
        $path = 'bukti_pembayaran/pembayaran_visit/'.uniqid().'.png';
        Storage::disk('visit_payment_proofs')->put($path, 'visit proof');
        $visit = Visit::create([
            'id_pengguna' => $this->kasirId(),
            'kode_visit' => 'VIS-PROOF-'.uniqid(),
            'tanggal_kunjungan' => now(),
            'biaya_masuk' => 15000,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
            'bukti_pembayaran' => $path,
        ]);

        $this->actingAs(Pengguna::where('username', 'kasir1')->firstOrFail(), 'sanctum')
            ->get('/api/v1/reports/payment-proofs/visits/'.$visit->id_visit)
            ->assertOk();

        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
            ->get('/api/v1/reports/payment-proofs/visits/'.$visit->id_visit)
            ->assertForbidden();

        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');
        $response = $owner->get('/api/v1/reports/payment-proofs/visits/'.$visit->id_visit);
        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame('visit proof', $response->streamedContent());
    }

    public function test_private_proof_is_not_available_through_public_storage_url(): void
    {
        $this->fakeStorage('local');
        $sale = $this->saleWithProof();
        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');

        $publicResponse = $owner->get('/storage/'.$sale->bukti_pembayaran);
        $this->assertContains($publicResponse->status(), [403, 404]);
        $this->assertNotSame(200, $publicResponse->status());
        $this->assertTrue(Storage::disk('local')->exists($sale->bukti_pembayaran));
    }

    private function saleWithProof(bool $withPath = true): Penjualan
    {
        $path = 'sales-payment-proofs/'.uniqid().'.png';
        if ($withPath) {
            Storage::disk('local')->put($path, 'sales proof');
        }

        return Penjualan::create(['id_pengguna' => $this->kasirId(), 'kode_penjualan' => 'SLS-PROOF-'.uniqid(), 'tanggal_penjualan' => now(), 'total_harga' => 100, 'metode_pembayaran' => 'qris', 'status_pembayaran' => 'pending', 'bukti_pembayaran' => $withPath ? $path : null]);
    }

    private function membershipWithProof(): PembayaranMembership
    {
        $member = DB::table('members')->first();
        $membership = Membership::where('id_member', $member->id_member)->first();
        if (! $membership) {
            $package = PaketMembership::firstOrFail();
            $membership = Membership::create(['id_member' => $member->id_member, 'id_paket_membership' => $package->id_paket_membership, 'harga_paket_snapshot' => $package->harga, 'durasi_paket_snapshot' => $package->durasi, 'tanggal_mulai' => '2026-11-01', 'tanggal_berakhir' => '2026-12-01', 'status_membership' => 'pending']);
        }
        $path = 'payment-proofs/'.uniqid().'.png';
        Storage::disk('local')->put($path, 'membership proof');

        return PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => $this->kasirId(), 'kode_pembayaran_membership' => 'PAY-PROOF-'.uniqid(), 'tanggal_pembayaran' => now(), 'jumlah_pembayaran' => 100, 'metode_pembayaran' => 'qris', 'status_pembayaran' => 'pending', 'bukti_pembayaran' => $path]);
    }

    private function kasirId(): int
    {
        return (int) Pengguna::where('username', 'kasir1')->value('id_pengguna');
    }
}
