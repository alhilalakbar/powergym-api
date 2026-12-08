<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ResetPenggunaPasswordRequest;
use App\Http\Requests\Api\V1\StoreKategoriProdukRequest;
use App\Http\Requests\Api\V1\StoreMemberRequest;
use App\Http\Requests\Api\V1\StorePaketMembershipRequest;
use App\Http\Requests\Api\V1\StorePenggunaRequest;
use App\Http\Requests\Api\V1\StoreProdukRequest;
use App\Http\Requests\Api\V1\StoreSupplierRequest;
use App\Http\Requests\Api\V1\UpdateKategoriProdukRequest;
use App\Http\Requests\Api\V1\UpdateMemberRequest;
use App\Http\Requests\Api\V1\UpdatePaketMembershipRequest;
use App\Http\Requests\Api\V1\UpdatePenggunaRequest;
use App\Http\Requests\Api\V1\UpdateProdukRequest;
use App\Http\Requests\Api\V1\UpdateSupplierRequest;
use App\Http\Resources\CashierProductResource;
use App\Http\Resources\MasterDataResource;
use App\Http\Resources\PenggunaResource;
use App\Models\KategoriProduk;
use App\Models\Member;
use App\Models\PaketMembership;
use App\Models\Pengguna;
use App\Models\Produk;
use App\Models\SupplierProduk;
use App\Services\InventoryPurchasingService;
use App\Services\LowStockNotificationService;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class MasterDataController extends Controller
{
    public function __construct(private InventoryPurchasingService $inventoryPurchasing) {}

    private function collection($query, Request $request, string $message)
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage)->withQueryString();

        return ApiResponse::success($message, MasterDataResource::collection($paginator->items()), ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()]);
    }

    public function users(Request $r)
    {
        $r->validate(['search' => ['sometimes', 'string', 'max:100']]);
        $q = Pengguna::with('role')->orderBy('username')->orderBy('id_pengguna');
        if ($r->filled('search')) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $r->input('search'));
            $term = '%'.$search.'%';
            $q->where(function ($query) use ($term): void {
                $query->where('nama_lengkap', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        return $this->collection($q, $r, 'Daftar pengguna berhasil diambil');
    }

    public function user(Pengguna $pengguna)
    {
        return ApiResponse::success('Detail pengguna berhasil diambil', new MasterDataResource($pengguna->load('role')));
    }

    public function storeUser(StorePenggunaRequest $r)
    {
        $data = $r->validated();
        $data['password'] = Hash::make($data['password']);

        return ApiResponse::success('Pengguna berhasil dibuat', new MasterDataResource(Pengguna::create($data)->load('role')), null, Response::HTTP_CREATED);
    }

    public function updateUser(UpdatePenggunaRequest $r, Pengguna $pengguna)
    {
        $data = $r->validated();
        if (isset($data['password']) && $data['password'] !== null) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $pengguna->update($data);

        return ApiResponse::success('Pengguna berhasil diperbarui', new MasterDataResource($pengguna->load('role')));
    }

    public function resetUserPassword(ResetPenggunaPasswordRequest $request, Pengguna $pengguna)
    {
        $temporaryPassword = Str::random(16);

        DB::transaction(function () use ($pengguna, $temporaryPassword): void {
            $pengguna->update([
                'password' => Hash::make($temporaryPassword),
                'wajib_ganti_password' => true,
            ]);
            $pengguna->tokens()->delete();
        });

        return ApiResponse::success('Password sementara berhasil dibuat', [
            'user' => new PenggunaResource($pengguna->fresh()->load('role')),
            'temporary_password' => $temporaryPassword,
        ]);
    }

    public function members(Request $r)
    {
        $q = Member::query();
        if ($r->filled('status_member') && $r->input('status_member') !== 'all') {
            $q->where('status_member', $r->input('status_member'));
        }
        if ($s = $r->input('search')) {
            $q->where(fn ($x) => $x->where('nama_member', 'like', "%$s%")->orWhere('kode_member', 'like', "%$s%"));
        }

        return $this->collection($q->orderBy('kode_member')->orderBy('id_member'), $r, 'Daftar member berhasil diambil');
    }

    public function member(Member $member)
    {
        return ApiResponse::success('Detail member berhasil diambil', new MasterDataResource($member));
    }

    public function storeMember(StoreMemberRequest $r)
    {
        $member = DB::transaction(fn (): Member => Member::create(['nama_member' => $r->validated('nama_member'), 'tanggal_daftar' => CarbonImmutable::now('Asia/Jakarta')->toDateString(), 'status_member' => 'aktif', 'kode_member' => $this->nextMasterCode('MBR')]), 5);

        return ApiResponse::success('Member berhasil dibuat', new MasterDataResource($member), null, 201);
    }

    public function updateMember(UpdateMemberRequest $r, Member $member)
    {
        $member->update(['nama_member' => $r->validated('nama_member')]);

        return ApiResponse::success('Member berhasil diperbarui', new MasterDataResource($member));
    }

    public function packages(Request $r)
    {
        $q = PaketMembership::query();
        if ($s = $r->input('search')) {
            $q->where(fn ($x) => $x->where('kode_paket_membership', 'like', "%$s%")->orWhere('nama_paket_membership', 'like', "%$s%"));
        }
        if ($r->input('status_paket', 'aktif') !== 'all') {
            $q->where('status_paket', $r->input('status_paket', 'aktif'));
        }

        return $this->collection($q->orderBy('kode_paket_membership')->orderBy('id_paket_membership'), $r, 'Daftar paket membership berhasil diambil');
    }

    public function cashierMembershipPackages(Request $r)
    {
        $q = PaketMembership::query()->where('status_paket', 'aktif');
        if ($s = $r->input('search')) {
            $q->where(fn ($x) => $x
                ->where('kode_paket_membership', 'like', "%$s%")
                ->orWhere('nama_paket_membership', 'like', "%$s%"));
        }

        return $this->collection(
            $q->orderBy('kode_paket_membership')->orderBy('id_paket_membership'),
            $r,
            'Daftar paket membership aktif berhasil diambil',
        );
    }

    public function package(PaketMembership $paket)
    {
        return ApiResponse::success('Detail paket berhasil diambil', new MasterDataResource($paket));
    }

    public function storePackage(StorePaketMembershipRequest $r)
    {
        $package = DB::transaction(fn (): PaketMembership => PaketMembership::create([...$r->validated(), 'kode_paket_membership' => $this->nextMasterCode('PKT')]), 5);

        return ApiResponse::success('Paket berhasil dibuat', new MasterDataResource($package), null, 201);
    }

    public function updatePackage(UpdatePaketMembershipRequest $r, PaketMembership $paket)
    {
        $paket->update($r->validated());

        return ApiResponse::success('Paket berhasil diperbarui', new MasterDataResource($paket));
    }

    public function categories(Request $r)
    {
        $q = KategoriProduk::query();
        if ($r->input('status_kategori', 'aktif') !== 'all') {
            $q->where('status_kategori', $r->input('status_kategori', 'aktif'));
        }
        if ($s = $r->input('search')) {
            $q->where('nama_kategori', 'like', "%$s%");
        }

        return $this->collection($q->orderBy('nama_kategori')->orderBy('id_kategori_produk'), $r, 'Daftar kategori berhasil diambil');
    }

    public function category(KategoriProduk $kategori)
    {
        return ApiResponse::success('Detail kategori berhasil diambil', new MasterDataResource($kategori));
    }

    public function storeCategory(StoreKategoriProdukRequest $r)
    {
        return ApiResponse::success('Kategori berhasil dibuat', new MasterDataResource(KategoriProduk::create($r->validated())), null, 201);
    }

    public function updateCategory(UpdateKategoriProdukRequest $r, KategoriProduk $kategori)
    {
        $kategori->update($r->validated());

        return ApiResponse::success('Kategori berhasil diperbarui', new MasterDataResource($kategori));
    }

    public function products(Request $r)
    {
        $q = Produk::with('kategori');
        if ($s = $r->input('search')) {
            $q->where(fn ($x) => $x->where('nama_produk', 'like', "%$s%")->orWhere('kode_produk', 'like', "%$s%"));
        }
        foreach (['id_kategori_produk', 'status_produk'] as $f) {
            if ($r->filled($f) && $r->input($f) !== 'all') {
                $q->where($f, $r->input($f));
            }
        }

        if ($r->boolean('low_stock_only')) {
            $q->where('status_produk', 'aktif')
                ->whereColumn('stok', '<=', 'stok_minimum');
        }

        $perPage = min(max((int) $r->input('per_page', 20), 1), 100);
        $paginator = $q->orderBy('kode_produk')->orderBy('id_produk')->paginate($perPage)->withQueryString();
        $capacities = $this->inventoryPurchasing->productCapacities(
            collect($paginator->items())->pluck('id_produk')->all()
        );
        $items = collect($paginator->items())->map(function (Produk $product) use ($capacities) {
            $snapshot = $capacities[$product->id_produk] ?? [];

            return array_merge($product->toArray(), $snapshot);
        });

        return ApiResponse::success('Daftar produk berhasil diambil', $items, ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()]);
    }

    public function cashierProducts(Request $r)
    {
        $q = Produk::with('kategori')->where('status_produk', 'aktif');
        if ($s = $r->input('search')) {
            $q->where(fn ($x) => $x
                ->where('nama_produk', 'like', "%$s%")
                ->orWhere('kode_produk', 'like', "%$s%"));
        }

        $perPage = min(max((int) $r->input('per_page', 20), 1), 100);
        $paginator = $q->orderBy('kode_produk')->orderBy('id_produk')->paginate($perPage)->withQueryString();

        return ApiResponse::success(
            'Daftar produk Kasir berhasil diambil',
            CashierProductResource::collection($paginator->items()),
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function product(Produk $produk)
    {
        return ApiResponse::success('Detail produk berhasil diambil', new MasterDataResource($produk->load('kategori')));
    }

    public function storeProduct(StoreProdukRequest $r)
    {
        $data = $r->validated();
        $data['stok'] = (int) ($data['stok'] ?? 0);
        $product = DB::transaction(fn (): Produk => Produk::create([...$data, 'kode_produk' => $this->nextMasterCode('PRD')])->fresh(), 5);

        return ApiResponse::success('Produk berhasil dibuat', new MasterDataResource($product), null, 201);
    }

    public function updateProduct(UpdateProdukRequest $r, Produk $produk)
    {
        $data = $r->validated();
        DB::transaction(function () use ($produk, $data): void {
            $product = Produk::whereKey($produk->getKey())->lockForUpdate()->firstOrFail();
            $product->update($data);
            app(LowStockNotificationService::class)->evaluate($product->fresh());
        });

        return ApiResponse::success('Produk berhasil diperbarui', new MasterDataResource($produk->fresh()->load('kategori')));
    }

    public function suppliers(Request $r)
    {
        $q = SupplierProduk::query();
        if ($r->input('status_supplier', 'aktif') !== 'all') {
            $q->where('status_supplier', $r->input('status_supplier', 'aktif'));
        }
        if ($s = $r->input('search')) {
            $q->where(fn ($x) => $x->where('nama_supplier', 'like', "%$s%")->orWhere('kode_supplier_produk', 'like', "%$s%"));
        }

        return $this->collection($q->orderBy('kode_supplier_produk')->orderBy('id_supplier_produk'), $r, 'Daftar supplier berhasil diambil');
    }

    public function supplier(SupplierProduk $supplier)
    {
        return ApiResponse::success('Detail supplier berhasil diambil', new MasterDataResource($supplier));
    }

    public function storeSupplier(StoreSupplierRequest $r)
    {
        $supplier = DB::transaction(fn (): SupplierProduk => SupplierProduk::create([...$r->validated(), 'kode_supplier_produk' => $this->nextMasterCode('SUP')]), 5);

        return ApiResponse::success('Supplier berhasil dibuat', new MasterDataResource($supplier), null, 201);
    }

    public function updateSupplier(UpdateSupplierRequest $r, SupplierProduk $supplier)
    {
        $supplier->update($r->validated());

        return ApiResponse::success('Supplier berhasil diperbarui', new MasterDataResource($supplier));
    }

    public function deactivateMember(Member $member)
    {
        $member->update(['status_member' => 'nonaktif']);

        return ApiResponse::success('Member dipindahkan ke recycle bin', new MasterDataResource($member->fresh()));
    }

    public function deactivate(Request $request, string $type, int $id)
    {
        [$model, $status] = $this->recycleTarget($type, $id);
        $model->update([$status => 'nonaktif']);

        return ApiResponse::success('Data dipindahkan ke recycle bin', new MasterDataResource($model->fresh()));
    }

    public function deactivateCategory(int $id)
    {
        return $this->deactivateType('kategori', $id);
    }

    public function deactivateProduct(int $id)
    {
        return $this->deactivateType('produk', $id);
    }

    public function deactivateSupplier(int $id)
    {
        return $this->deactivateType('supplier', $id);
    }

    public function deactivatePackage(int $id)
    {
        return $this->deactivateType('paket', $id);
    }

    private function deactivateType(string $type, int $id)
    {
        [$model, $status] = $this->recycleTarget($type, $id);
        $model->update([$status => 'nonaktif']);
        if ($type === 'produk') {
            app(LowStockNotificationService::class)->evaluate($model->fresh());
        }

        return ApiResponse::success('Data dipindahkan ke recycle bin', new MasterDataResource($model->fresh()));
    }

    public function recycleBin(Request $request)
    {
        $requested = $request->filled('type')
            ? [$request->string('type')->toString()]
            : ['kategori', 'produk', 'supplier', 'paket', 'member'];
        if ($request->user()->role->nama_role === 'Owner') {
            if (in_array('member', $requested, true)) {
                if ($request->filled('type')) {
                    abort(403, 'Recycle bin member hanya dapat diakses Admin.');
                }
                $requested = array_values(array_diff($requested, ['member']));
            }
        }
        if ($request->input('type') === 'member' && $request->user()->role->nama_role !== 'Admin') {
            abort(403, 'Recycle bin member hanya dapat diakses Admin.');
        }
        if (! in_array($request->user()->role->nama_role, ['Owner', 'Admin'], true)) {
            abort(403, 'Recycle bin hanya dapat diakses Owner atau Admin.');
        }
        if ($requested === []) {
            return ApiResponse::success('Recycle bin berhasil diambil', [], ['current_page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1]);
        }
        $queries = collect($requested)->map(fn ($type) => $this->recycleQuery($type))->values();
        $union = $queries->reduce(fn ($carry, $query) => $carry ? $carry->unionAll($query) : $query);
        $query = DB::query()->fromSub($union, 'recycle_bin')->orderBy('type')->orderByDesc('id');
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $term = '%'.$request->input('search').'%';
                $q->where('name', 'like', $term)->orWhere('code', 'like', $term);
            });
        }
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage)->withQueryString();
        $data = collect($paginator->items())->map(fn ($row) => ['type' => $row->type, 'data' => ['id' => $row->id, 'code' => $row->code, 'name' => $row->name, 'status' => $row->status]])->values();

        return ApiResponse::success('Recycle bin berhasil diambil', $data, ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()]);
    }

    public function restore(string $type, int $id)
    {
        if ($type === 'member' && request()->user()->role->nama_role !== 'Admin') {
            abort(403, 'Member hanya dapat dipulihkan Admin.');
        }
        [$model, $status] = $this->recycleTarget($type, $id);
        $model->update([$status => 'aktif']);
        if ($type === 'produk') {
            DB::transaction(function () use ($model): void {
                $product = Produk::whereKey($model->getKey())->lockForUpdate()->firstOrFail();
                app(LowStockNotificationService::class)->evaluate($product->fresh());
            });
        }

        return ApiResponse::success('Data berhasil dipulihkan', new MasterDataResource($model->fresh()));
    }

    private function recycleQuery(string $type)
    {
        return match ($type) {
            'kategori' => DB::table('kategori_produk')->where('status_kategori', 'nonaktif')->selectRaw("'kategori' as type, id_kategori_produk as id, NULL as code, nama_kategori as name, status_kategori as status"),
            'produk' => DB::table('produk')->where('status_produk', 'nonaktif')->selectRaw("'produk' as type, id_produk as id, kode_produk as code, nama_produk as name, status_produk as status"),
            'supplier' => DB::table('supplier_produk')->where('status_supplier', 'nonaktif')->selectRaw("'supplier' as type, id_supplier_produk as id, kode_supplier_produk as code, nama_supplier as name, status_supplier as status"),
            'paket' => DB::table('paket_membership')->where('status_paket', 'nonaktif')->selectRaw("'paket' as type, id_paket_membership as id, kode_paket_membership as code, nama_paket_membership as name, status_paket as status"),
            'member' => DB::table('members')->where('status_member', 'nonaktif')->selectRaw("'member' as type, id_member as id, kode_member as code, nama_member as name, status_member as status"),
            default => abort(404, 'Tipe recycle bin tidak valid'),
        };
    }

    private function recycleTarget(string $type, int $id): array
    {
        [$class, $status] = $this->recycleClass($type);

        return [$class::whereKey($id)->firstOrFail(), $status];
    }

    private function recycleClass(string $type): array
    {
        return match ($type) {
            'kategori' => [KategoriProduk::class, 'status_kategori'], 'produk' => [Produk::class, 'status_produk'], 'supplier' => [SupplierProduk::class, 'status_supplier'], 'paket' => [PaketMembership::class, 'status_paket'], 'member' => [Member::class, 'status_member'], default => abort(404, 'Tipe recycle bin tidak valid'),
        };
    }

    private function nextMasterCode(string $prefix): string
    {
        $sentinelDate = '1970-01-01';
        DB::table('counter_kode')->insertOrIgnore(['jenis_kode' => $prefix, 'tanggal_kode' => $sentinelDate, 'nilai_terakhir' => 0]);
        $counter = DB::table('counter_kode')->where(['jenis_kode' => $prefix, 'tanggal_kode' => $sentinelDate])->lockForUpdate()->firstOrFail();
        $table = match ($prefix) {
            'MBR' => 'members', 'PRD' => 'produk', 'SUP' => 'supplier_produk', 'PKT' => 'paket_membership',
            default => throw new \InvalidArgumentException('Master code prefix tidak valid.'),
        };
        $column = match ($prefix) {
            'MBR' => 'kode_member', 'PRD' => 'kode_produk', 'SUP' => 'kode_supplier_produk', 'PKT' => 'kode_paket_membership',
        };
        $maximumExisting = (int) DB::table($table)->where($column, 'like', $prefix.'-%')->max(DB::raw("CAST(SUBSTRING_INDEX(`{$column}`, '-', -1) AS UNSIGNED)"));
        $next = max((int) $counter->nilai_terakhir, $maximumExisting) + 1;
        DB::table('counter_kode')->where('id_counter_kode', $counter->id_counter_kode)->update(['nilai_terakhir' => $next]);

        return $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
