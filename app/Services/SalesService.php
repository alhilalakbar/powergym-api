<?php

namespace App\Services;

use App\Exceptions\PaymentConflictException;
use App\Models\DetailPenjualan;
use App\Models\Penjualan;
use App\Models\Produk;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SalesService
{
    public function __construct(private InventoryPurchasingService $inventory) {}

    public function create(int $userId, array $data): Penjualan
    {
        return DB::transaction(function () use ($userId, $data): Penjualan {
            $quantities = collect($data['details'])
                ->groupBy('id_produk')
                ->map(fn ($rows): int => (int) $rows->sum('jumlah'));
            $products = Produk::whereIn('id_produk', $quantities->keys())->get()->keyBy('id_produk');
            $totalCents = 0;

            $sale = Penjualan::create([
                'id_pengguna' => $userId,
                'kode_penjualan' => $this->nextCode(),
                'tanggal_penjualan' => now('Asia/Jakarta'),
                'total_harga' => '0.00',
                'metode_pembayaran' => $data['metode_pembayaran'],
                'status_pembayaran' => 'pending',
            ]);

            foreach ($quantities as $productId => $quantity) {
                $product = $products->get($productId);
                if (! $product) {
                    throw new PaymentConflictException('Produk tidak ditemukan.');
                }
                if ($product->status_produk !== 'aktif') {
                    throw new PaymentConflictException('Produk tidak aktif.');
                }

                $unitCents = $this->toCents((string) $product->harga);
                $subtotalCents = $unitCents * $quantity;
                $totalCents += $subtotalCents;
                DetailPenjualan::create([
                    'id_penjualan' => $sale->id_penjualan,
                    'id_produk' => $product->id_produk,
                    'jumlah' => $quantity,
                    'harga_jual_satuan' => $this->fromCents($unitCents),
                    'subtotal' => $this->fromCents($subtotalCents),
                ]);
            }

            $sale->update(['total_harga' => $this->fromCents($totalCents)]);

            return $sale->fresh()->load(['details.produk', 'pengguna']);
        }, 5);
    }

    public function uploadProof(Penjualan $sale, UploadedFile $file): Penjualan
    {
        $path = null;
        $oldPath = null;
        try {
            $result = DB::transaction(function () use ($sale, $file, &$path, &$oldPath): Penjualan {
                $locked = Penjualan::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->status_pembayaran !== 'pending') {
                    throw new PaymentConflictException('Transaksi terminal tidak dapat diubah.');
                }
                if ($locked->metode_pembayaran !== 'qris') {
                    throw new PaymentConflictException('Bukti pembayaran hanya berlaku untuk QRIS.');
                }
                $oldPath = $locked->bukti_pembayaran;
                $path = $file->store('bukti_pembayaran/transaksi_penjualan', 'sales_payment_proofs');
                $locked->update(['bukti_pembayaran' => $path]);

                return $locked->fresh()->load(['details.produk', 'pengguna']);
            });
            if ($oldPath && $oldPath !== $path) {
                $this->deleteProof($oldPath);
            }

            return $result;
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('sales_payment_proofs')->delete($path);
            }
            throw $exception;
        }
    }

    private function deleteProof(string $path): void
    {
        if (str_starts_with($path, 'bukti_pembayaran/transaksi_penjualan/')) {
            Storage::disk('sales_payment_proofs')->delete($path);

            return;
        }

        Storage::disk('local')->delete($path);
    }

    public function confirm(Penjualan $sale): Penjualan
    {
        return DB::transaction(function () use ($sale): Penjualan {
            $sale = Penjualan::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
            if ($sale->status_pembayaran !== 'pending') {
                throw new PaymentConflictException('Transaksi sudah berstatus terminal.');
            }
            if ($sale->metode_pembayaran === 'qris' && ! $sale->bukti_pembayaran) {
                throw new PaymentConflictException('Bukti pembayaran QRIS wajib tersedia.');
            }

            $details = DetailPenjualan::where('id_penjualan', $sale->id_penjualan)
                ->lockForUpdate()->get();
            foreach ($details as $detail) {
                $consumed = $this->inventory->consume($detail->id_produk, (int) $detail->jumlah);
                if ($consumed['hpp_complete']) {
                    $detail->update(['hpp_satuan' => number_format((float) $consumed['hpp_satuan'], 2, '.', '')]);
                }
            }

            $sale->update([
                'status_pembayaran' => 'berhasil',
                'waktu_pembayaran_berhasil' => $sale->waktu_pembayaran_berhasil ?? $this->successfulPaymentTimestamp(),
            ]);

            return $sale->fresh()->load(['details.produk', 'pengguna']);
        }, 5);
    }

    public function cancel(Penjualan $sale): Penjualan
    {
        return DB::transaction(function () use ($sale): Penjualan {
            $sale = Penjualan::whereKey($sale->getKey())->lockForUpdate()->firstOrFail();
            if ($sale->status_pembayaran !== 'pending') {
                throw new PaymentConflictException('Transaksi sudah berstatus terminal.');
            }
            $sale->update(['status_pembayaran' => 'dibatalkan']);

            return $sale->fresh()->load(['details.produk', 'pengguna']);
        });
    }

    private function nextCode(): string
    {
        $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        DB::table('counter_kode')->insertOrIgnore(['jenis_kode' => 'SLS', 'tanggal_kode' => $date, 'nilai_terakhir' => 0]);
        $counter = DB::table('counter_kode')->where(['jenis_kode' => 'SLS', 'tanggal_kode' => $date])->lockForUpdate()->firstOrFail();
        $next = $counter->nilai_terakhir + 1;
        DB::table('counter_kode')->where('id_counter_kode', $counter->id_counter_kode)->update(['nilai_terakhir' => $next]);

        return 'SLS-'.CarbonImmutable::parse($date)->format('Ymd').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function toCents(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function successfulPaymentTimestamp(): string
    {
        return CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
    }
}
