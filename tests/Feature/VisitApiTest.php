<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VisitApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kasir_can_create_qris_visit_with_backend_fee_and_pending_status(): void
    {
        $response = $this->asKasir()->postJson('/api/v1/visits', [
            'metode_pembayaran' => 'qris',
            'biaya_masuk' => 1,
            'status_pembayaran' => 'berhasil',
        ])->assertCreated();

        $data = $response->json('data');
        $this->assertMatchesRegularExpression('/^VIS-\d{8}-\d{4}$/', $data['kode_visit']);
        $this->assertSame('15000.00', $data['biaya_masuk']);
        $this->assertSame('qris', $data['metode_pembayaran']);
        $this->assertSame('pending', $data['status_pembayaran']);
        $this->assertSame($this->kasir()->id_pengguna, $data['id_pengguna']);
        $this->assertDatabaseHas('visits', [
            'id_visit' => $data['id_visit'],
            'biaya_masuk' => 15000,
            'status_pembayaran' => 'pending',
            'bukti_pembayaran' => null,
        ]);
    }

    public function test_kasir_can_create_cash_visit_and_confirm_it(): void
    {
        $visit = $this->createVisit('tunai');
        $this->assertSame('pending', $visit['status_pembayaran']);

        $expected = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/confirm')
            ->assertOk()
            ->assertJsonPath('data.status_pembayaran', 'berhasil')
            ->assertJsonPath('data.waktu_pembayaran_berhasil', CarbonImmutable::createFromFormat('Y-m-d H:i:s', $expected, 'Asia/Jakarta')->toISOString(true));

        $this->assertSame($expected, Visit::findOrFail($visit['id_visit'])->getRawOriginal('waktu_pembayaran_berhasil'));
    }

    public function test_visit_can_be_listed_and_shown(): void
    {
        $visit = $this->createVisit('tunai');
        $this->asKasir()->getJson('/api/v1/visits')->assertOk()->assertJsonPath('data.0.id_visit', $visit['id_visit']);
        $this->asKasir()->getJson('/api/v1/visits/'.$visit['id_visit'])->assertOk()->assertJsonPath('data.kode_visit', $visit['kode_visit']);
        $this->asKasir()->getJson('/api/v1/visits/99999999')->assertNotFound();
    }

    public function test_visit_index_search_matches_full_partial_and_literal_wildcards(): void
    {
        $first = Visit::create([
            'id_pengguna' => Pengguna::where('username', 'kasir1')->firstOrFail()->id_pengguna,
            'kode_visit' => 'VIS-SEARCH-ALPHA', 'tanggal_kunjungan' => now(),
            'biaya_masuk' => 15000, 'metode_pembayaran' => 'tunai', 'status_pembayaran' => 'pending',
        ]);
        Visit::create([
            'id_pengguna' => Pengguna::where('username', 'kasir1')->firstOrFail()->id_pengguna,
            'kode_visit' => 'VIS-SEARCH-BETA', 'tanggal_kunjungan' => now(),
            'biaya_masuk' => 15000, 'metode_pembayaran' => 'qris', 'status_pembayaran' => 'berhasil',
        ]);

        $this->asKasir()->getJson('/api/v1/visits?search=VIS-SEARCH-ALPHA')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_visit', $first->kode_visit);
        $this->asKasir()->getJson('/api/v1/visits?search=SEARCH')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->asKasir()->getJson('/api/v1/visits?search=_')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->asKasir()->getJson('/api/v1/visits?search=SEARCH&status_pembayaran=berhasil&metode_pembayaran=qris')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_visit', 'VIS-SEARCH-BETA');
        $this->asKasir()->getJson('/api/v1/visits?search=SEARCH&per_page=1&page=2')
            ->assertOk()->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_visit_search_is_validated(): void
    {
        $this->asKasir()->getJson('/api/v1/visits?search[]=invalid')->assertUnprocessable();
        $this->asKasir()->getJson('/api/v1/visits?search='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_pending_visit_can_be_cancelled_and_is_terminal(): void
    {
        $visit = $this->createVisit('qris');
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/cancel')->assertOk()->assertJsonPath('data.status_pembayaran', 'dibatalkan');
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/confirm')->assertConflict();
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/cancel')->assertConflict();
    }

    public function test_successful_visit_cannot_be_confirmed_or_cancelled_again(): void
    {
        $visit = $this->createVisit('tunai');
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/confirm')->assertOk();
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/confirm')->assertConflict();
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/cancel')->assertConflict();
    }

    public function test_cancelled_visit_does_not_receive_success_timestamp(): void
    {
        $visit = $this->createVisit('tunai');
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/cancel')->assertOk();

        $stored = Visit::findOrFail($visit['id_visit']);
        $this->assertSame('dibatalkan', $stored->status_pembayaran);
        $this->assertNull($stored->waktu_pembayaran_berhasil);
    }

    public function test_pending_qris_visit_accepts_proof_and_exposes_only_availability(): void
    {
        $this->fakeStorage('visit_payment_proofs');
        $visit = $this->createVisit('qris');

        $this->asKasir()
            ->post('/api/v1/visits/'.$visit['id_visit'].'/proof', [
                'bukti_pembayaran' => UploadedFile::fake()->image('visit-proof.png'),
            ])
            ->assertOk()
            ->assertJsonPath('data.bukti_pembayaran', true);

        $stored = Visit::findOrFail($visit['id_visit'])->bukti_pembayaran;
        $this->assertStringStartsWith('bukti_pembayaran/pembayaran_visit/', $stored);
        Storage::disk('visit_payment_proofs')->assertExists($stored);
        $this->assertArrayNotHasKey('path', $this->asKasir()->getJson('/api/v1/visits/'.$visit['id_visit'])->json('data'));
    }

    public function test_visit_proof_is_rejected_for_cash_and_terminal_visits(): void
    {
        $this->fakeStorage('visit_payment_proofs');
        $cash = $this->createVisit('tunai');
        $this->asKasir()->post('/api/v1/visits/'.$cash['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('cash-proof.png'),
        ])->assertConflict();

        $successful = $this->createVisit('tunai');
        $this->asKasir()->postJson('/api/v1/visits/'.$successful['id_visit'].'/confirm')->assertOk();
        $this->asKasir()->post('/api/v1/visits/'.$successful['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('terminal-proof.png'),
        ])->assertConflict();

        $cancelled = $this->createVisit('qris');
        $this->asKasir()->postJson('/api/v1/visits/'.$cancelled['id_visit'].'/cancel')->assertOk();
        $this->asKasir()->post('/api/v1/visits/'.$cancelled['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('cancelled-proof.png'),
        ])->assertConflict();
    }

    public function test_pending_visit_proof_can_be_replaced_and_old_file_is_removed(): void
    {
        $this->fakeStorage('visit_payment_proofs');
        $visit = $this->createVisit('qris');
        $this->asKasir()->post('/api/v1/visits/'.$visit['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('first.png'),
        ])->assertOk();
        $oldPath = Visit::findOrFail($visit['id_visit'])->bukti_pembayaran;
        Storage::disk('visit_payment_proofs')->assertExists($oldPath);

        $this->asKasir()->post('/api/v1/visits/'.$visit['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('second.png'),
        ])->assertOk();
        $newPath = Visit::findOrFail($visit['id_visit'])->bukti_pembayaran;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('visit_payment_proofs')->assertMissing($oldPath);
        Storage::disk('visit_payment_proofs')->assertExists($newPath);
    }

    public function test_qris_visit_cannot_be_confirmed_without_proof(): void
    {
        $visit = $this->createVisit('qris');
        $this->asKasir()->postJson('/api/v1/visits/'.$visit['id_visit'].'/confirm')->assertConflict();
        $this->assertSame('pending', Visit::findOrFail($visit['id_visit'])->status_pembayaran);
    }

    public function test_failed_visit_proof_update_cleans_new_file_and_preserves_old_file(): void
    {
        $this->fakeStorage('visit_payment_proofs');
        $visit = $this->createVisit('qris');
        $this->asKasir()->post('/api/v1/visits/'.$visit['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('existing.png'),
        ])->assertOk();
        $oldPath = Visit::findOrFail($visit['id_visit'])->bukti_pembayaran;

        Event::listen('eloquent.updated: '.Visit::class, static function (): void {
            throw new \RuntimeException('simulated visit proof failure');
        });
        try {
            $this->asKasir()->post('/api/v1/visits/'.$visit['id_visit'].'/proof', [
                'bukti_pembayaran' => UploadedFile::fake()->image('failed.png'),
            ])->assertServerError();
        } finally {
            Event::forget('eloquent.updated: '.Visit::class);
        }

        Storage::disk('visit_payment_proofs')->assertExists($oldPath);
        $this->assertSame($oldPath, Visit::findOrFail($visit['id_visit'])->bukti_pembayaran);
        $this->assertCount(1, Storage::disk('visit_payment_proofs')->allFiles());
    }

    public function test_visits_require_kasir_and_valid_method(): void
    {
        $this->getJson('/api/v1/visits')->assertUnauthorized();
        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')->getJson('/api/v1/visits')->assertForbidden();
        $this->asKasir()->postJson('/api/v1/visits', ['metode_pembayaran' => 'transfer'])->assertUnprocessable();
    }

    public function test_owner_has_read_only_visit_access_and_admin_is_denied(): void
    {
        $visit = $this->createVisit('qris');
        $owner = $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum');

        $owner->getJson('/api/v1/visits')
            ->assertOk()
            ->assertJsonPath('data.0.id_visit', $visit['id_visit']);
        $owner->getJson('/api/v1/visits/'.$visit['id_visit'])
            ->assertOk()
            ->assertJsonPath('data.kode_visit', $visit['kode_visit']);

        $owner->postJson('/api/v1/visits', ['metode_pembayaran' => 'tunai'])->assertForbidden();
        $owner->post('/api/v1/visits/'.$visit['id_visit'].'/proof', [
            'bukti_pembayaran' => UploadedFile::fake()->image('owner-proof.png'),
        ])->assertForbidden();
        $owner->postJson('/api/v1/visits/'.$visit['id_visit'].'/confirm')->assertForbidden();
        $owner->postJson('/api/v1/visits/'.$visit['id_visit'].'/cancel')->assertForbidden();

        $admin = $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum');
        $admin->getJson('/api/v1/visits')->assertForbidden();
        $admin->getJson('/api/v1/visits/'.$visit['id_visit'])->assertForbidden();
        $admin->postJson('/api/v1/visits', ['metode_pembayaran' => 'tunai'])->assertForbidden();
    }

    public function test_historical_nullable_payment_fields_remain_readable(): void
    {
        $visit = Visit::create([
            'id_pengguna' => $this->kasir()->id_pengguna,
            'kode_visit' => 'VIS-HIST-'.uniqid(),
            'tanggal_kunjungan' => now('Asia/Jakarta'),
            'biaya_masuk' => 25000,
            'metode_pembayaran' => null,
            'status_pembayaran' => null,
            'bukti_pembayaran' => null,
        ]);

        $this->asKasir()->getJson('/api/v1/visits/'.$visit->id_visit)
            ->assertOk()
            ->assertJsonPath('data.metode_pembayaran', null)
            ->assertJsonPath('data.status_pembayaran', null)
            ->assertJsonPath('data.bukti_pembayaran', false);

        $visit->update(['bukti_pembayaran' => 'visit-proofs/historical-proof.png']);
        $this->asKasir()->getJson('/api/v1/visits/'.$visit->id_visit)
            ->assertOk()
            ->assertJsonPath('data.bukti_pembayaran', true);
    }

    public function test_failed_visit_creation_rolls_back_visit_and_counter(): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        $before = DB::table('counter_kode')->where(['jenis_kode' => 'VIS', 'tanggal_kode' => $date])->value('nilai_terakhir');
        Event::listen('eloquent.created: '.Visit::class, static function (): void {
            throw new \RuntimeException('simulated visit creation failure');
        });

        try {
            $this->asKasir()->postJson('/api/v1/visits', ['metode_pembayaran' => 'tunai'])->assertServerError();
        } finally {
            Event::forget('eloquent.created: '.Visit::class);
        }

        $after = DB::table('counter_kode')->where(['jenis_kode' => 'VIS', 'tanggal_kode' => $date])->value('nilai_terakhir');
        $this->assertSame($before, $after);
        $this->assertDatabaseMissing('visits', ['kode_visit' => 'VIS-'.$date.'-'.str_pad((string) (((int) $before) + 1), 4, '0', STR_PAD_LEFT)]);
    }

    public function test_failed_visit_confirmation_rolls_back_status_and_timestamp(): void
    {
        $visit = Visit::findOrFail($this->createVisit('tunai')['id_visit']);
        Event::listen('eloquent.updated: '.Visit::class, static function (): void {
            throw new \RuntimeException('simulated visit confirmation failure');
        });

        try {
            $this->asKasir()->postJson('/api/v1/visits/'.$visit->id_visit.'/confirm')->assertServerError();
        } finally {
            Event::forget('eloquent.updated: '.Visit::class);
        }

        $stored = $visit->fresh();
        $this->assertSame('pending', $stored->status_pembayaran);
        $this->assertNull($stored->waktu_pembayaran_berhasil);
    }

    public function test_visit_counter_is_unique_per_date_and_restarts_on_new_date(): void
    {
        $firstDate = CarbonImmutable::create(2030, 1, 2, 10, 0, 0, 'Asia/Jakarta');
        $secondDate = $firstDate->addDay();

        CarbonImmutable::setTestNow($firstDate);
        try {
            $first = $this->createVisit('tunai');
            $second = $this->createVisit('qris');
            CarbonImmutable::setTestNow($secondDate);
            $third = $this->createVisit('tunai');
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertStringEndsWith('-0001', $first['kode_visit']);
        $this->assertStringEndsWith('-0002', $second['kode_visit']);
        $this->assertStringEndsWith('-0001', $third['kode_visit']);
        $this->assertSame(2, Visit::whereDate('tanggal_kunjungan', $firstDate->toDateString())->count());
        $this->assertSame(1, Visit::whereDate('tanggal_kunjungan', $secondDate->toDateString())->count());
    }

    private function createVisit(string $method): array
    {
        return $this->asKasir()->postJson('/api/v1/visits', ['metode_pembayaran' => $method])->assertCreated()->json('data');
    }

    private function kasir(): Pengguna
    {
        return Pengguna::where('username', 'kasir1')->firstOrFail();
    }

    private function asKasir(): self
    {
        return $this->actingAs($this->kasir(), 'sanctum');
    }
}
