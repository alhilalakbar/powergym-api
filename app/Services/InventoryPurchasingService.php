<?php
namespace App\Services;

use App\Exceptions\PaymentConflictException;
use App\Models\{DetailPenerimaanPembelian,DetailPembelianStok,DetailPermintaanPembelian,DetailStokAwal,PembelianStok,PenerimaanPembelian,PermintaanPembelian,Produk,StokAwal,SupplierProduk,IdempotencyKey};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

class InventoryPurchasingService
{
    public function request(int $userId, array $data): PermintaanPembelian
    {
        return DB::transaction(function () use ($userId, $data) {
            $productIds = collect($data['details'])->pluck('id_produk');
            if ($productIds->count() !== $productIds->unique()->count()) {
                throw new PaymentConflictException('Produk tidak boleh duplikat dalam satu permintaan.');
            }
            $products = Produk::whereIn('id_produk', collect($data['details'])->pluck('id_produk'))->lockForUpdate()->get()->keyBy('id_produk');
            foreach ($data['details'] as $detail) {
                if (! $products->has($detail['id_produk']) || $products[$detail['id_produk']]->status_produk !== 'aktif') {
                    throw new PaymentConflictException('Produk tidak aktif untuk permintaan pembelian baru.');
                }
            }
            $request = PermintaanPembelian::create(['id_pengaju'=>$userId,'kode_permintaan'=>$this->code('PRQ'),'tanggal_permintaan'=>now('Asia/Jakarta'),'status_permintaan'=>'pending','alasan'=>$data['alasan'] ?? null,'catatan'=>$data['catatan'] ?? null]);
            foreach ($data['details'] as $detail) DetailPermintaanPembelian::create(['id_permintaan'=>$request->id_permintaan,'id_produk'=>$detail['id_produk'],'jumlah_diminta'=>$detail['jumlah_diminta'],'jumlah_disetujui'=>null,'catatan'=>$detail['catatan'] ?? null]);
            return $request->load('details.produk');
            });
     }

    public function updateRequest(PermintaanPembelian $request, int $userId, array $data): PermintaanPembelian
    {
        return DB::transaction(function () use ($request, $userId, $data) {
            $request = PermintaanPembelian::whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if ($request->status_permintaan !== 'pending') {
                throw new PaymentConflictException('Hanya permintaan pending yang dapat diedit.');
            }
            if ($request->purchases()->exists()) {
                throw new PaymentConflictException('Permintaan yang sudah digunakan dalam pembelian tidak dapat diedit.');
            }
            $productIds = collect($data['details'])->pluck('id_produk');
            if ($productIds->count() !== $productIds->unique()->count()) {
                throw new PaymentConflictException('Produk tidak boleh duplikat dalam satu permintaan.');
            }
            $products = Produk::whereIn('id_produk', $productIds)->lockForUpdate()->get()->keyBy('id_produk');
            foreach ($data['details'] as $detail) {
                if (! $products->has($detail['id_produk']) || $products[$detail['id_produk']]->status_produk !== 'aktif') {
                    throw new PaymentConflictException('Produk tidak aktif untuk permintaan pembelian.');
                }
            }
            DetailPermintaanPembelian::where('id_permintaan', $request->id_permintaan)->delete();
            foreach ($data['details'] as $detail) DetailPermintaanPembelian::create(['id_permintaan'=>$request->id_permintaan,'id_produk'=>$detail['id_produk'],'jumlah_diminta'=>$detail['jumlah_diminta'],'jumlah_disetujui'=>null,'catatan'=>$detail['catatan'] ?? null]);
            $request->update(['alasan'=>$data['alasan'] ?? null,'catatan'=>$data['catatan'] ?? null,'status_permintaan'=>'pending','id_penyetuju'=>null,'tanggal_persetujuan'=>null]);
            return $request->fresh()->load(['details.produk','pengaju','penyetuju']);
        });
    }

    public function decide(PermintaanPembelian $request, int $ownerId, string $status, ?string $catatan, array $decisions): PermintaanPembelian
    {
        return DB::transaction(function () use ($request,$ownerId,$status,$catatan,$decisions) {
            $request=PermintaanPembelian::whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if ($request->status_permintaan !== 'pending') throw new PaymentConflictException('Permintaan pembelian sudah diproses.');
            $details = DetailPermintaanPembelian::where('id_permintaan',$request->id_permintaan)->lockForUpdate()->get()->keyBy('id_detail_permintaan');
            $payload = collect($decisions)->keyBy('id_detail_permintaan');
            if ($payload->count() !== $details->count() || $payload->keys()->map(fn($id)=>(int)$id)->sort()->values()->all() !== $details->keys()->map(fn($id)=>(int)$id)->sort()->values()->all()) {
                throw new PaymentConflictException('Seluruh detail permintaan wajib diputuskan satu kali.');
            }
            $products = Produk::whereIn('id_produk',$details->pluck('id_produk'))->lockForUpdate()->get()->keyBy('id_produk');
            foreach ($details as $detail) {
                $approved = (int)$payload[$detail->id_detail_permintaan]['jumlah_disetujui'];
                if (! $products->has($detail->id_produk) || $products[$detail->id_produk]->status_produk !== 'aktif') {
                    throw new PaymentConflictException('Permintaan tidak dapat disetujui karena terdapat produk tidak aktif.');
                }
                if ($approved > (int)$detail->jumlah_diminta) {
                    throw ValidationException::withMessages([
                        "details.{$detail->id_detail_permintaan}.jumlah_disetujui" => 'Jumlah disetujui tidak boleh melebihi jumlah diminta.',
                    ]);
                }
                $detail->update(['jumlah_disetujui'=>$approved]);
            }
            $finalStatus = $details->contains(fn($detail)=>(int)$payload[$detail->id_detail_permintaan]['jumlah_disetujui'] > 0) ? 'disetujui' : 'ditolak';
            if ($status !== $finalStatus) throw new PaymentConflictException('Status keputusan tidak konsisten dengan jumlah persetujuan detail.');
            $request->update(['id_penyetuju'=>$ownerId,'status_permintaan'=>$finalStatus,'tanggal_persetujuan'=>now('Asia/Jakarta'),'catatan_persetujuan'=>$catatan]);
            return $request->fresh()->load('details.produk');
        });
    }

    public function purchase(int $userId, array $data, ?string $idempotencyKey = null, ?string $requestId = null): PembelianStok
    {
        $normalizedDetails = $this->normalizePurchaseDetails($data['details']);
        $hashData = $data;
        $hashData['id_permintaan'] = (int) $data['id_permintaan'];
        $hashData['id_supplier_produk'] = (int) $data['id_supplier_produk'];
        $hashData['details'] = $normalizedDetails->map(fn (array $row) => [
            'id_produk' => (int) $row['id_produk'],
            'jumlah' => (int) $row['jumlah'],
            'harga_beli_satuan' => number_format((float) $row['harga_beli_satuan'], 2, '.', ''),
        ])->sortBy('id_produk')->values()->all();
        $hash = hash('sha256', json_encode($this->canonicalize($hashData), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        try {
            $result = DB::transaction(function () use ($userId,$data,$normalizedDetails,$idempotencyKey,$hash) {
            if ($idempotencyKey !== null) {
                DB::table('idempotency_keys')->insertOrIgnore(['key'=>$idempotencyKey,'endpoint'=>'POST /pembelian-stok','id_pengguna'=>$userId,'request_hash'=>$hash,'status'=>'processing','created_at'=>now(),'updated_at'=>now()]);
                $idem=IdempotencyKey::where(['key'=>$idempotencyKey,'endpoint'=>'POST /pembelian-stok','id_pengguna'=>$userId])->lockForUpdate()->firstOrFail();
                if ($idem->request_hash !== $hash) throw new PaymentConflictException('Idempotency key digunakan untuk payload berbeda.');
                if ($idem->status === 'completed') return PembelianStok::findOrFail($idem->id_pembelian_stok)->load('details.produk');
            }
            $request=PermintaanPembelian::with('details')->whereKey($data['id_permintaan'])->lockForUpdate()->firstOrFail();
            if ($request->status_permintaan !== 'disetujui') throw new PaymentConflictException('Pembelian hanya dapat dibuat dari permintaan yang disetujui.');
            $supplier = SupplierProduk::whereKey($data['id_supplier_produk'])->lockForUpdate()->firstOrFail();
            if ($supplier->status_supplier !== 'aktif') throw new PaymentConflictException('Supplier tidak aktif untuk pembelian baru.');
            $rows=$normalizedDetails;
            $products=Produk::whereIn('id_produk',$rows->pluck('id_produk'))->lockForUpdate()->get()->keyBy('id_produk');
            foreach ($rows as $row) {
                if (!$products->has($row['id_produk']) || $products[$row['id_produk']]->status_produk !== 'aktif') {
                    throw new PaymentConflictException('Produk tidak aktif untuk pembelian baru.');
                }
            }
             $requested=$request->details->groupBy('id_produk')->map(fn($items)=>(int)$items->sum('jumlah_disetujui'));
             if ($rows->isEmpty() || $rows->contains(fn($d)=>!$requested->has($d['id_produk']) || (int)$requested->get($d['id_produk']) <= 0 || (int)$d['jumlah'] <= 0)) throw new PaymentConflictException('Detail pembelian tidak sesuai persetujuan permintaan.');
            // Generate the business code only after replay/conflict checks and all
            // purchase validations. The global counter connection remains unchanged
            // because it is shared by other transaction-code families.
            $code = $this->code('PUR');
             $purchase=PembelianStok::create(['id_permintaan'=>$request->id_permintaan,'id_supplier_produk'=>$data['id_supplier_produk'],'id_pengguna'=>$userId,'kode_pembelian'=>$code,'tanggal_pembelian'=>now('Asia/Jakarta'),'metode_pembayaran'=>$data['metode_pembayaran'],'status_pembayaran'=>'belum_lunas','total_harga'=>0,'status_penerimaan'=>'belum_diterima','status_pembelian'=>'draft']);
            $total=0;
             foreach($rows as $row){$quantity=(int)$row['jumlah']; $price=(float)$row['harga_beli_satuan']; $subtotal=$quantity*$price; $total+=$subtotal; DetailPembelianStok::create(['id_pembelian_stok'=>$purchase->id_pembelian_stok,'id_produk'=>$row['id_produk'],'jumlah'=>$quantity,'harga_beli_satuan'=>$price,'subtotal'=>$subtotal]);}
              $purchase->update(['total_harga'=>$total]);
              $result=$purchase->fresh()->load('details.produk');
              if ($idempotencyKey !== null) IdempotencyKey::whereKey($idem->getKey())->update(['status'=>'completed','id_pembelian_stok'=>$result->id_pembelian_stok,'updated_at'=>now()]);
              return $result;
            });
            Log::info('purchase.create.transaction_committed',['request_id'=>$requestId,'idempotency_key'=>$idempotencyKey,'user_id'=>$userId,'purchase_id'=>$result->id_pembelian_stok,'purchase_code'=>$result->kode_pembelian]);
            return $result;
        } catch (Throwable $e) {
            Log::warning('purchase.create.transaction_rolled_back',['request_id'=>$requestId,'idempotency_key'=>$idempotencyKey,'user_id'=>$userId,'exception'=>get_class($e),'message'=>$e->getMessage()]);
            throw $e;
        }
     }

     public function confirmPurchase(PembelianStok $purchase): PembelianStok
     {
         return DB::transaction(function () use ($purchase) {
             $purchase = PembelianStok::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
             if ($purchase->status_pembelian !== 'draft') {
                 throw new PaymentConflictException('Hanya draft yang dapat dikonfirmasi menjadi dipesan.');
             }

             $request = PermintaanPembelian::whereKey($purchase->id_permintaan)->lockForUpdate()->firstOrFail();
             if ($request->status_permintaan !== 'disetujui') {
                 throw new PaymentConflictException('Permintaan pembelian belum disetujui.');
             }
             $approved = DetailPermintaanPembelian::where('id_permintaan', $request->id_permintaan)
                 ->lockForUpdate()->get()->groupBy('id_produk')
                 ->map(fn ($rows) => (int) $rows->sum('jumlah_disetujui'));
             $ordered = DetailPembelianStok::whereHas('purchase', fn ($q) => $q
                 ->where('id_permintaan', $request->id_permintaan)
                 ->where('status_pembelian', 'dipesan'))
                 ->select('id_produk', DB::raw('SUM(jumlah) AS total'))
                 ->groupBy('id_produk')->pluck('total', 'id_produk')->map(fn ($v) => (int) $v);
             $details = $purchase->details()->lockForUpdate()->get();
             if ($details->isEmpty()) throw new PaymentConflictException('Detail pembelian wajib diisi.');
             foreach ($details->groupBy('id_produk')->map(fn ($rows) => (int) $rows->sum('jumlah')) as $productId => $quantity) {
                 if (!$approved->has($productId) || $quantity + (int) $ordered->get($productId, 0) > (int) $approved->get($productId, 0)) {
                     throw new PaymentConflictException('Konfirmasi melebihi sisa kuota persetujuan.');
                 }
             }
             $purchase->update(['status_pembelian' => 'dipesan']);
             return $purchase->fresh()->load(['details.produk', 'supplier', 'request']);
         });
     }

     public function payPurchase(PembelianStok $purchase, int $userId, ?UploadedFile $proof = null): PembelianStok
     {
         $path = null;
         try {
             return DB::transaction(function () use ($purchase, $userId, $proof, &$path) {
                 $locked = PembelianStok::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
                 if ($locked->status_pembelian !== 'dipesan') throw new PaymentConflictException('Hanya pembelian dipesan yang dapat dilunasi.');
                 if ($locked->status_pembayaran !== 'belum_lunas') throw new PaymentConflictException('Pembelian sudah lunas.');
                 if ($locked->metode_pembayaran === 'transfer' && !$proof && !$locked->bukti_pembayaran) {
                     throw new PaymentConflictException('Bukti pembayaran transfer wajib tersedia.');
                 }
                 if ($proof) $path = $proof->store('bukti_pembayaran', 'purchase_documents');
                 $locked->update([
                     'bukti_pembayaran' => $path ?? $locked->bukti_pembayaran,
                     'status_pembayaran' => 'lunas',
                     'tanggal_pelunasan' => now('Asia/Jakarta'),
                     'id_pelunas' => $userId,
                 ]);
                 return $locked->fresh()->load(['details.produk', 'supplier', 'request', 'paidBy']);
             });
         } catch (Throwable $exception) {
             if ($path) Storage::disk('purchase_documents')->delete($path);
             throw $exception;
         }
     }

     public function uploadDocument(PembelianStok $purchase, string $type, UploadedFile $file, int $userId): PembelianStok
     {
         $directory = $type === 'bukti_nota' ? 'bukti_nota' : 'bukti_pembayaran';
         $column = $type === 'bukti_nota' ? 'bukti_nota' : 'bukti_pembayaran';
         $path = null;
         try {
             $result = DB::transaction(function () use ($purchase, $directory, $column, $file, $userId, &$path, $type) {
                 $locked = PembelianStok::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
                 $oldPath = $locked->{$column};
                 $path = $file->store($directory, 'purchase_documents');
                 $locked->update([$column => $path]);
                 Log::info('purchase.document.replaced', [
                     'user_id' => $userId, 'purchase_id' => $locked->id_pembelian_stok,
                     'document_type' => $type, 'old_path' => $oldPath,
                     'new_path' => $path, 'replaced_at' => now('Asia/Jakarta')->toIso8601String(),
                 ]);
                 return $locked->fresh()->load(['details.produk', 'supplier', 'request', 'paidBy']);
             });
             return $result;
         } catch (Throwable $exception) {
             if ($path) Storage::disk('purchase_documents')->delete($path);
             throw $exception;
         }
     }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (array_is_list($value)) return array_map(fn ($item) => $this->canonicalize($item), $value);
        ksort($value);
        return array_map(fn ($item) => $this->canonicalize($item), $value);
    }

    public function updatePurchase(PembelianStok $purchase, array $data): PembelianStok
    {
        return DB::transaction(function () use ($purchase, $data) {
            $purchase = PembelianStok::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
             if ($purchase->status_pembelian !== 'draft') throw new PaymentConflictException('Hanya draft yang dapat diedit.');
            if ($purchase->receipts()->exists()) throw new PaymentConflictException('Pembelian yang sudah memiliki penerimaan tidak dapat diedit.');
            $request = PermintaanPembelian::with('details')->whereKey($purchase->id_permintaan)->lockForUpdate()->firstOrFail();
            if ($request->status_permintaan !== 'disetujui') throw new PaymentConflictException('Permintaan pembelian tidak lagi disetujui.');
            $supplier = SupplierProduk::whereKey($data['id_supplier_produk'])->lockForUpdate()->firstOrFail();
            if ($supplier->status_supplier !== 'aktif') throw new PaymentConflictException('Supplier tidak aktif untuk pembelian.');
            $rows = $this->normalizePurchaseDetails($data['details']);
            $products = Produk::whereIn('id_produk', $rows->pluck('id_produk'))->lockForUpdate()->get()->keyBy('id_produk');
            foreach ($rows as $row) if (!$products->has($row['id_produk']) || $products[$row['id_produk']]->status_produk !== 'aktif') throw new PaymentConflictException('Produk tidak aktif untuk pembelian.');
            $requested = $request->details->groupBy('id_produk')->map(fn($items)=>(int)$items->sum('jumlah_disetujui'));
             $prior = DetailPembelianStok::whereHas('purchase', fn($q)=>$q->where('id_permintaan',$request->id_permintaan)->where('id_pembelian_stok','<>',$purchase->id_pembelian_stok)->where('status_pembelian','dipesan'))->select('id_produk',DB::raw('SUM(jumlah) AS total'))->groupBy('id_produk')->pluck('total','id_produk')->map(fn($v)=>(int)$v);
            foreach ($rows->groupBy('id_produk')->map(fn($items)=>(int)$items->sum('jumlah')) as $productId=>$quantity) if (!$requested->has($productId) || $quantity+(int)$prior->get($productId,0)>(int)$requested->get($productId,0)) throw new PaymentConflictException('Akumulasi pembelian melebihi permintaan.');
            DetailPembelianStok::where('id_pembelian_stok',$purchase->id_pembelian_stok)->delete();
            $total=0;
            foreach($rows as $row){$quantity=(int)$row['jumlah'];$price=(float)$row['harga_beli_satuan'];$subtotal=$quantity*$price;$total+=$subtotal;DetailPembelianStok::create(['id_pembelian_stok'=>$purchase->id_pembelian_stok,'id_produk'=>$row['id_produk'],'jumlah'=>$quantity,'harga_beli_satuan'=>$price,'subtotal'=>$subtotal]);}
             $purchase->update(['id_supplier_produk'=>$supplier->id_supplier_produk,'metode_pembayaran'=>$data['metode_pembayaran'],'total_harga'=>$total]);
             return $purchase->fresh()->load(['details.produk','supplier','request']);
             });
     }

    public function cancelPurchase(PembelianStok $purchase, int $userId, string $reason): PembelianStok
    {
        return DB::transaction(function () use ($purchase, $userId, $reason) {
            $purchase = PembelianStok::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
             if ($purchase->status_pembelian === 'dibatalkan') throw new PaymentConflictException('Pembelian sudah dibatalkan.');
             if ($purchase->status_pembayaran === 'lunas') throw new PaymentConflictException('Pembelian lunas tidak dapat dibatalkan.');
             if ($purchase->receipts()->exists()) throw new PaymentConflictException('Pembelian yang sudah memiliki penerimaan tidak dapat dibatalkan.');
            $purchase->update(['status_pembelian'=>'dibatalkan','tanggal_pembatalan'=>now('Asia/Jakarta'),'id_pembatal'=>$userId,'alasan_pembatalan'=>$reason]);
            return $purchase->fresh()->load(['details.produk','supplier','request','cancelledBy']);
        });
    }

    public function receive(PembelianStok $purchase, int $userId, array $data): PenerimaanPembelian
    {
        $code = $this->code('RCV');
        return DB::transaction(function () use ($purchase,$userId,$data,$code) {
            $purchase=PembelianStok::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
             if ($purchase->status_pembelian !== 'dipesan') throw new PaymentConflictException('Receiving hanya dapat dilakukan pada pembelian yang dipesan.');
            $details=DetailPembelianStok::where('id_pembelian_stok',$purchase->id_pembelian_stok)->lockForUpdate()->get()->keyBy('id_detail_pembelian_stok');
            $received=DB::table('detail_penerimaan_pembelian')->join('penerimaan_pembelian','penerimaan_pembelian.id_penerimaan','=','detail_penerimaan_pembelian.id_penerimaan')->where('penerimaan_pembelian.id_pembelian_stok',$purchase->id_pembelian_stok)->selectRaw('id_detail_pembelian_stok, SUM(jumlah) total')->groupBy('id_detail_pembelian_stok')->pluck('total','id_detail_pembelian_stok');
            if(empty($data['details'])) throw new PaymentConflictException('Detail penerimaan wajib diisi.');
            $requestedQuantities = collect($data['details'])->groupBy('id_detail_pembelian_stok')->map(fn ($rows) => (int) $rows->sum('jumlah'));
            foreach ($requestedQuantities as $detailId => $requestedQuantity) {
                $detail = $details[$detailId] ?? null;
                if (!$detail || $requestedQuantity <= 0 || $requestedQuantity > $detail->jumlah - (int) ($received[$detailId] ?? 0)) {
                    throw new PaymentConflictException('Jumlah penerimaan melebihi jumlah pesanan.');
                }
            }
             $receipt=PenerimaanPembelian::create(['id_pembelian_stok'=>$purchase->id_pembelian_stok,'id_penerima'=>$userId,'kode_penerimaan'=>$code,'tanggal_penerimaan'=>now('Asia/Jakarta'),'catatan'=>$data['catatan'] ?? null]);
            foreach($data['details'] as $row){$detail=$details[$row['id_detail_pembelian_stok']] ?? null; $qty=(int)($row['jumlah'] ?? 0); if(!$detail || $qty<=0 || $qty > $detail->jumlah-(int)($received[$detail->id_detail_pembelian_stok]??0)) throw new PaymentConflictException('Jumlah penerimaan melebihi jumlah pesanan.'); DetailPenerimaanPembelian::create(['id_penerimaan'=>$receipt->id_penerimaan,'id_detail_pembelian_stok'=>$detail->id_detail_pembelian_stok,'jumlah'=>$qty,'qty_tersisa'=>$qty]); Produk::whereKey($detail->id_produk)->lockForUpdate()->increment('stok',$qty);}
            $all=true; $any=false; foreach($details as $detail){$sum=(int)($received[$detail->id_detail_pembelian_stok]??0)+(int)collect($data['details'])->where('id_detail_pembelian_stok',$detail->id_detail_pembelian_stok)->sum('jumlah'); $all=$all&&$sum===$detail->jumlah; $any=$any||$sum>0;}
             $purchase->update(['status_penerimaan'=>$all?'selesai_diterima':($any?'diterima_sebagian':'belum_diterima')]); return $receipt->load('details.purchaseDetail');
         });
    }

    private function normalizePurchaseDetails(array $details)
    {
        $grouped = collect($details)->groupBy('id_produk');
        return $grouped->map(function ($rows, $productId) {
            $prices = $rows->pluck('harga_beli_satuan')->map(fn($price)=>number_format((float)$price, 2, '.', ''))->unique();
            if ($prices->count() > 1) throw new PaymentConflictException('Harga satuan produk yang sama harus konsisten.');
            return ['id_produk'=>(int)$productId,'jumlah'=>(int)$rows->sum('jumlah'),'harga_beli_satuan'=>(float)$prices->first()];
        })->values();
    }

    public function opening(int $userId,array $data): StokAwal
    {
        return DB::transaction(function()use($userId,$data){
            if(StokAwal::exists()) throw new PaymentConflictException('Dokumen stok awal sudah tersedia.');
            $stock=StokAwal::create(['id_pengguna'=>$userId,'kode_stok_awal'=>$this->code('STK'),'tanggal_pencatatan'=>now('Asia/Jakarta'),'catatan'=>$data['catatan']??null,'status_stok_awal'=>'draft']);
            $this->replaceOpeningDetails($stock, $data['details'], false);
            return $stock->load('details.produk');
        });
    }

    public function updateOpening(StokAwal $stock, array $data): StokAwal
    {
        return DB::transaction(function () use ($stock, $data) {
            $locked = StokAwal::whereKey($stock->id_stok_awal)->lockForUpdate()->firstOrFail();
            if ($locked->status_stok_awal !== 'draft') throw new PaymentConflictException('Dokumen posted tidak dapat diubah.');
            $this->replaceOpeningDetails($locked, $data['details'], true);
            $locked->update(['catatan' => $data['catatan'] ?? null]);
            return $locked->fresh()->load('details.produk');
        });
    }

    public function deleteOpening(StokAwal $stock): void
    {
        DB::transaction(function () use ($stock) {
            $locked = StokAwal::whereKey($stock->id_stok_awal)->lockForUpdate()->firstOrFail();
            if ($locked->status_stok_awal !== 'draft') throw new PaymentConflictException('Dokumen posted tidak dapat dihapus.');
            DetailStokAwal::where('id_stok_awal', $locked->id_stok_awal)->delete();
            $locked->delete();
        });
    }

    public function postOpening(StokAwal $stock): StokAwal
    {
        return DB::transaction(function () use ($stock) {
            $locked = StokAwal::whereKey($stock->id_stok_awal)->lockForUpdate()->firstOrFail();
            if ($locked->status_stok_awal !== 'draft') throw new PaymentConflictException('Dokumen stok awal sudah diposting.');
            $details = DetailStokAwal::where('id_stok_awal', $locked->id_stok_awal)->lockForUpdate()->get();
            if ($details->isEmpty()) throw new PaymentConflictException('Dokumen stok awal tidak memiliki detail.');
            foreach ($details as $detail) {
                $product = Produk::whereKey($detail->id_produk)->lockForUpdate()->firstOrFail();
                if ($product->status_produk !== 'aktif') throw new PaymentConflictException('Produk tidak aktif untuk posting stok awal.');
                $detail->update(['qty_tersisa' => $detail->jumlah]);
                $product->increment('stok', $detail->jumlah);
            }
            $locked->update(['status_stok_awal' => 'posted']);
            return $locked->fresh()->load('details.produk');
        });
    }

    private function replaceOpeningDetails(StokAwal $stock, array $rows, bool $clear): void
    {
        if ($clear) DetailStokAwal::where('id_stok_awal', $stock->id_stok_awal)->delete();
        $products = Produk::whereIn('id_produk', collect($rows)->pluck('id_produk'))->get()->keyBy('id_produk');
        foreach ($rows as $row) {
            $product = $products->get($row['id_produk']);
            if (!$product || $product->status_produk !== 'aktif') throw new PaymentConflictException('Produk tidak aktif untuk stok awal.');
            $qty = (int) $row['jumlah'];
            $price = (float) $row['harga_perolehan_satuan'];
            DetailStokAwal::create(['id_stok_awal'=>$stock->id_stok_awal,'id_produk'=>$product->id_produk,'jumlah'=>$qty,'harga_perolehan_satuan'=>$price,'subtotal'=>$qty*$price,'qty_tersisa'=>0]);
        }
    }

    public function consume(int $productId,int $quantity): array
    {
        return DB::transaction(function()use($productId,$quantity){if($quantity<=0)throw new PaymentConflictException('Jumlah konsumsi harus lebih besar dari nol.');$product=Produk::whereKey($productId)->lockForUpdate()->firstOrFail();if($product->stok<$quantity)throw new PaymentConflictException('Stok tidak mencukupi.');$batches=[]; $opening=DetailStokAwal::join('stok_awal','stok_awal.id_stok_awal','=','detail_stok_awal.id_stok_awal')->where('detail_stok_awal.id_produk',$productId)->where('stok_awal.status_stok_awal','posted')->where('qty_tersisa','>',0)->lockForUpdate()->get(['detail_stok_awal.*','stok_awal.tanggal_pencatatan as batch_date']);foreach($opening as $b)$batches[]=['type'=>'opening','id'=>$b->id_detail_stok_awal,'qty'=>$b->qty_tersisa,'cost'=>(float)$b->harga_perolehan_satuan,'date'=>$b->batch_date];$receipts=DetailPenerimaanPembelian::join('penerimaan_pembelian','penerimaan_pembelian.id_penerimaan','=','detail_penerimaan_pembelian.id_penerimaan')->join('detail_pembelian_stok','detail_pembelian_stok.id_detail_pembelian_stok','=','detail_penerimaan_pembelian.id_detail_pembelian_stok')->where('detail_pembelian_stok.id_produk',$productId)->where('qty_tersisa','>',0)->lockForUpdate()->get(['detail_penerimaan_pembelian.*','penerimaan_pembelian.tanggal_penerimaan as batch_date','detail_pembelian_stok.harga_beli_satuan as cost']);foreach($receipts as $b)$batches[]=['type'=>'receipt','id'=>$b->id_detail_penerimaan,'qty'=>$b->qty_tersisa,'cost'=>(float)$b->cost,'date'=>$b->batch_date];usort($batches,fn($a,$b)=>[$a['date'],$a['type'],$a['id']]<=>[$b['date'],$b['type'],$b['id']]);$remaining=$quantity;$cost=0;foreach($batches as $batch){if(!$remaining)break;$take=min($remaining,$batch['qty']);$cost+=$take*$batch['cost'];$remaining-=$take;if($batch['type']==='opening')DetailStokAwal::whereKey($batch['id'])->update(['qty_tersisa'=>$batch['qty']-$take]);else DetailPenerimaanPembelian::whereKey($batch['id'])->update(['qty_tersisa'=>$batch['qty']-$take]);}if($remaining)throw new PaymentConflictException('Batch stok tidak mencukupi.');$product->decrement('stok',$quantity);return ['quantity'=>$quantity,'total_cost'=>$cost,'hpp_satuan'=>$cost/$quantity];});
    }

    private function lockCounter(string $prefix): object
    {
        $date=CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $counter=DB::connection('counter');
        $counter->table('counter_kode')->insertOrIgnore(['jenis_kode'=>$prefix,'tanggal_kode'=>$date,'nilai_terakhir'=>0]);
        return $counter->table('counter_kode')->where(['jenis_kode'=>$prefix,'tanggal_kode'=>$date])->lockForUpdate()->firstOrFail();
    }

    private function code(string $prefix): string
    {
        $date=CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $counter=DB::connection('counter');
        return $counter->transaction(function () use ($counter,$prefix,$date) {
            $counter->table('counter_kode')->insertOrIgnore(['jenis_kode'=>$prefix,'tanggal_kode'=>$date,'nilai_terakhir'=>0]);
            $row=$counter->table('counter_kode')->where(['jenis_kode'=>$prefix,'tanggal_kode'=>$date])->lockForUpdate()->firstOrFail();
            $next=(int)$row->nilai_terakhir+1;
            $counter->table('counter_kode')->where('id_counter_kode',$row->id_counter_kode)->update(['nilai_terakhir'=>$next]);
            return $prefix.'-'.CarbonImmutable::parse($date)->format('Ymd').'-'.str_pad($next,4,'0',STR_PAD_LEFT);
        });
    }
}
