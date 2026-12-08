<?php

namespace App\Services;

use App\Exceptions\PaymentConflictException;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VisitService
{
    public const ENTRY_FEE = 15000;

    public function create(int $userId, string $method): Visit
    {
        return DB::transaction(function () use ($userId, $method): Visit {
            return Visit::create([
                'id_pengguna' => $userId,
                'kode_visit' => $this->nextCode(),
                'tanggal_kunjungan' => now('Asia/Jakarta'),
                'biaya_masuk' => self::ENTRY_FEE,
                'metode_pembayaran' => $method,
                'status_pembayaran' => 'pending',
                'bukti_pembayaran' => null,
            ])->load('pengguna');
        }, 5);
    }

    public function confirm(Visit $visit): Visit
    {
        return DB::transaction(function () use ($visit): Visit {
            $visit = Visit::whereKey($visit->getKey())->lockForUpdate()->firstOrFail();
            if ($visit->status_pembayaran !== 'pending') {
                throw new PaymentConflictException('Transaksi visit sudah berstatus terminal.');
            }
            if ($visit->metode_pembayaran === 'qris' && ! $visit->bukti_pembayaran) {
                throw new PaymentConflictException('Bukti pembayaran QRIS wajib tersedia.');
            }
            $visit->update([
                'status_pembayaran' => 'berhasil',
                'waktu_pembayaran_berhasil' => $visit->waktu_pembayaran_berhasil ?? $this->successfulPaymentTimestamp(),
            ]);

            return $visit->fresh()->load('pengguna');
        }, 5);
    }

    public function uploadProof(Visit $visit, UploadedFile $file): Visit
    {
        $path = null;
        $oldPath = null;

        try {
            $result = DB::transaction(function () use ($visit, $file, &$path, &$oldPath): Visit {
                $locked = Visit::whereKey($visit->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->status_pembayaran !== 'pending') {
                    throw new PaymentConflictException('Transaksi visit terminal tidak dapat diubah.');
                }
                if ($locked->metode_pembayaran !== 'qris') {
                    throw new PaymentConflictException('Bukti pembayaran hanya berlaku untuk QRIS.');
                }

                $oldPath = $locked->bukti_pembayaran;
                $path = $file->store('bukti_pembayaran/pembayaran_visit', 'visit_payment_proofs');
                $locked->update(['bukti_pembayaran' => $path]);

                return $locked->fresh()->load('pengguna');
            }, 5);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('visit_payment_proofs')->delete($path);
            }
            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $result->bukti_pembayaran) {
            $this->deleteProof($oldPath);
        }

        return $result;
    }

    public function cancel(Visit $visit): Visit
    {
        return DB::transaction(function () use ($visit): Visit {
            $visit = Visit::whereKey($visit->getKey())->lockForUpdate()->firstOrFail();
            if ($visit->status_pembayaran !== 'pending') {
                throw new PaymentConflictException('Transaksi visit sudah berstatus terminal.');
            }
            $visit->update(['status_pembayaran' => 'dibatalkan']);

            return $visit->fresh()->load('pengguna');
        }, 5);
    }

    private function deleteProof(string $path): void
    {
        if (str_starts_with($path, 'bukti_pembayaran/pembayaran_visit/')) {
            Storage::disk('visit_payment_proofs')->delete($path);

            return;
        }

        Storage::disk('local')->delete($path);
    }

    private function nextCode(): string
    {
        $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        DB::table('counter_kode')->insertOrIgnore(['jenis_kode' => 'VIS', 'tanggal_kode' => $date, 'nilai_terakhir' => 0]);
        $counter = DB::table('counter_kode')->where(['jenis_kode' => 'VIS', 'tanggal_kode' => $date])->lockForUpdate()->firstOrFail();
        $next = $counter->nilai_terakhir + 1;
        DB::table('counter_kode')->where('id_counter_kode', $counter->id_counter_kode)->update(['nilai_terakhir' => $next]);

        return 'VIS-'.CarbonImmutable::parse($date)->format('Ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function successfulPaymentTimestamp(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
    }
}
