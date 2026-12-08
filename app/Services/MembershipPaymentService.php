<?php

namespace App\Services;

use App\Exceptions\PaymentConflictException;
use App\Models\Membership;
use App\Models\PaketMembership;
use App\Models\PembayaranMembership;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MembershipPaymentService
{
    public function createMembership(int $memberId, int $packageId): Membership
    {
        return DB::transaction(function () use ($memberId, $packageId): Membership {
            $package = PaketMembership::whereKey($packageId)->lockForUpdate()->firstOrFail();
            if ($package->status_paket !== 'aktif') {
                throw new PaymentConflictException('Paket membership tidak aktif.');
            }
            $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

            return Membership::create([
                'id_member' => $memberId,
                'id_paket_membership' => $package->id_paket_membership,
                'harga_paket_snapshot' => $package->harga,
                'durasi_paket_snapshot' => $package->durasi,
                'tanggal_mulai' => $today,
                'tanggal_berakhir' => $today,
                'status_membership' => 'pending',
            ]);
        });
    }

    public function createPayment(Membership $membership, string $method, int $userId): PembayaranMembership
    {
        return DB::transaction(function () use ($membership, $method, $userId): PembayaranMembership {
            $membership = Membership::whereKey($membership->getKey())->lockForUpdate()->firstOrFail();
            if ($membership->pembayaran()->exists()) {
                throw new PaymentConflictException('Membership sudah memiliki pembayaran.');
            }
            if ($membership->harga_paket_snapshot === null) {
                throw new PaymentConflictException('Snapshot harga membership tidak tersedia.');
            }

            return PembayaranMembership::create(['id_membership' => $membership->id_membership, 'id_pengguna' => $userId, 'kode_pembayaran_membership' => $this->nextCode(), 'tanggal_pembayaran' => now('Asia/Jakarta'), 'jumlah_pembayaran' => $membership->harga_paket_snapshot, 'metode_pembayaran' => $method, 'status_pembayaran' => 'pending']);
        }, 5);
    }

    public function uploadProof(PembayaranMembership $payment, UploadedFile $file): PembayaranMembership
    {
        $path = null;
        $oldPath = null;
        try {
            $result = DB::transaction(function () use ($payment, $file, &$path, &$oldPath): PembayaranMembership {
                $locked = PembayaranMembership::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->status_pembayaran !== 'pending') {
                    throw new PaymentConflictException('Pembayaran terminal tidak dapat diubah.');
                }
                if ($locked->metode_pembayaran !== 'qris') {
                    throw new PaymentConflictException('Bukti pembayaran hanya berlaku untuk QRIS.');
                }
                $oldPath = $locked->bukti_pembayaran;
                $path = $file->store('bukti_pembayaran/pembayaran_membership', 'membership_payment_proofs');
                $locked->update(['bukti_pembayaran' => $path]);

                return $locked->fresh();
            });
            if ($oldPath && $oldPath !== $path) {
                $this->deleteProof($oldPath);
            }

            return $result;
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('membership_payment_proofs')->delete($path);
            }
            throw $exception;
        }
    }

    private function deleteProof(string $path): void
    {
        if (str_starts_with($path, 'bukti_pembayaran/pembayaran_membership/')) {
            Storage::disk('membership_payment_proofs')->delete($path);

            return;
        }

        Storage::disk('local')->delete($path);
    }

    public function confirm(PembayaranMembership $payment): PembayaranMembership
    {
        return DB::transaction(function () use ($payment): PembayaranMembership {
            $payment = PembayaranMembership::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            if ($payment->status_pembayaran !== 'pending') {
                throw new PaymentConflictException('Pembayaran sudah berstatus terminal.');
            }
            if ($payment->metode_pembayaran === 'qris' && ! $payment->bukti_pembayaran) {
                throw new PaymentConflictException('Bukti pembayaran QRIS wajib tersedia.');
            }
            $membership = Membership::whereKey($payment->id_membership)->lockForUpdate()->firstOrFail();
            if ($membership->durasi_paket_snapshot === null) {
                throw new PaymentConflictException('Snapshot durasi membership tidak tersedia.');
            }
            $previous = Membership::where('id_member', $membership->id_member)->where('id_membership', '!=', $membership->id_membership)->where('status_membership', 'aktif')->latest('tanggal_berakhir')->first();
            $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
            $start = $previous && CarbonImmutable::parse($previous->tanggal_berakhir)->greaterThanOrEqualTo($today) ? CarbonImmutable::parse($previous->tanggal_berakhir)->addDay() : $today;
            $end = $start->addMonthsNoOverflow((int) $membership->durasi_paket_snapshot)->subDay();
            $membership->update(['tanggal_mulai' => $start->toDateString(), 'tanggal_berakhir' => $end->toDateString(), 'status_membership' => 'aktif']);
            $payment->update([
                'status_pembayaran' => 'berhasil',
                'waktu_pembayaran_berhasil' => $payment->waktu_pembayaran_berhasil ?? $this->successfulPaymentTimestamp(),
            ]);

            return $payment->fresh()->load('membership');
        });
    }

    public function cancel(PembayaranMembership $payment): PembayaranMembership
    {
        return DB::transaction(function () use ($payment): PembayaranMembership {
            $payment = PembayaranMembership::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            if ($payment->status_pembayaran !== 'pending') {
                throw new PaymentConflictException('Pembayaran sudah berstatus terminal.');
            }
            $payment->update(['status_pembayaran' => 'dibatalkan']);

            return $payment->fresh();
        });
    }

    private function nextCode(): string
    {
        $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        DB::table('counter_kode')->insertOrIgnore(['jenis_kode' => 'PAY', 'tanggal_kode' => $date, 'nilai_terakhir' => 0]);
        $counter = DB::table('counter_kode')->where('jenis_kode', 'PAY')->where('tanggal_kode', $date)->lockForUpdate()->firstOrFail();
        $next = $counter->nilai_terakhir + 1;
        DB::table('counter_kode')->where('id_counter_kode', $counter->id_counter_kode)->update(['nilai_terakhir' => $next]);

        return 'PAY-'.CarbonImmutable::parse($date)->format('Ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function successfulPaymentTimestamp(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
    }
}
