<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MasterDataController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MembershipPaymentController;
use App\Http\Controllers\Api\V1\InventoryPurchasingController;
use App\Http\Controllers\Api\V1\SalesController;
use App\Http\Controllers\Api\V1\RfidController;
use App\Http\Controllers\Api\V1\MemberCheckinController;
use App\Http\Controllers\Api\V1\VisitController;
use App\Http\Controllers\Api\V1\ReportingController;
use App\Http\Controllers\Api\V1\PurchasingReportController;
use App\Http\Controllers\Api\V1\ReportModuleController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MemberStatusController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\FcmDeviceTokenController;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'API siap digunakan',
            'data' => ['version' => 'v1'],
            'errors' => null,
            'meta' => null,
        ]);
    });

    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'password.change'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/me', [AuthController::class, 'updateOwnProfile']);
        Route::post('/auth/change-password', [AuthController::class, 'changeOwnPassword']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('notifications/device-token', [FcmDeviceTokenController::class, 'register']);
        Route::delete('notifications/device-token', [FcmDeviceTokenController::class, 'revoke']);
        Route::middleware('role:Owner,Admin,Kasir')->get('dashboard', [DashboardController::class, 'show']);
        Route::middleware('role:Owner,Admin')->get('notifications/active', [NotificationController::class, 'active']);
        Route::middleware('role:Kasir')->get('member-status', [MemberStatusController::class, 'show']);
        Route::middleware('role:Owner,Admin')->group(function (): void {
            Route::get('pengguna', [MasterDataController::class, 'users']);
            Route::post('pengguna', [MasterDataController::class, 'storeUser']);
            Route::get('pengguna/{pengguna}', [MasterDataController::class, 'user']);
            Route::put('pengguna/{pengguna}', [MasterDataController::class, 'updateUser']);
            Route::post('pengguna/{pengguna}/reset-password', [MasterDataController::class, 'resetUserPassword'])->middleware('role:Owner');
            Route::get('paket-membership', [MasterDataController::class, 'packages']);
            Route::post('paket-membership', [MasterDataController::class, 'storePackage']);
            Route::get('paket-membership/{paket}', [MasterDataController::class, 'package']);
            Route::put('paket-membership/{paket}', [MasterDataController::class, 'updatePackage']);
            Route::get('kategori-produk', [MasterDataController::class, 'categories']);
            Route::post('kategori-produk', [MasterDataController::class, 'storeCategory']);
            Route::get('kategori-produk/{kategori}', [MasterDataController::class, 'category']);
            Route::put('kategori-produk/{kategori}', [MasterDataController::class, 'updateCategory']);
            Route::get('produk', [MasterDataController::class, 'products']);
            Route::post('produk', [MasterDataController::class, 'storeProduct']);
            Route::get('produk/{produk}', [MasterDataController::class, 'product']);
            Route::put('produk/{produk}', [MasterDataController::class, 'updateProduct']);
            Route::get('supplier', [MasterDataController::class, 'suppliers']);
            Route::post('supplier', [MasterDataController::class, 'storeSupplier']);
            Route::get('supplier/{supplier}', [MasterDataController::class, 'supplier']);
            Route::put('supplier/{supplier}', [MasterDataController::class, 'updateSupplier']);
            Route::post('kategori-produk/{id}/deactivate', [MasterDataController::class, 'deactivateCategory'])->whereNumber('id');
            Route::post('produk/{id}/deactivate', [MasterDataController::class, 'deactivateProduct'])->whereNumber('id');
            Route::post('supplier/{id}/deactivate', [MasterDataController::class, 'deactivateSupplier'])->whereNumber('id');
            Route::post('paket-membership/{id}/deactivate', [MasterDataController::class, 'deactivatePackage'])->whereNumber('id');
        });
        Route::middleware('role:Owner,Admin,Kasir')->group(function (): void {
            Route::get('members', [MasterDataController::class, 'members']);
            Route::get('members/{member}', [MasterDataController::class, 'member']);
        });
        Route::middleware('role:Admin,Kasir')->group(function (): void {
            Route::post('members', [MasterDataController::class, 'storeMember']);
            Route::put('members/{member}', [MasterDataController::class, 'updateMember']);
        });
        Route::middleware('role:Admin')->group(function (): void {
            Route::post('members/{member}/deactivate', [MasterDataController::class, 'deactivateMember']);
        });
        Route::middleware('role:Owner,Admin')->group(function (): void {
            Route::get('recycle-bin', [MasterDataController::class, 'recycleBin']);
            Route::post('recycle-bin/{type}/{id}/restore', [MasterDataController::class, 'restore'])->whereNumber('id');
        });
        Route::middleware('role:Owner,Kasir')->group(function (): void {
            Route::get('visits', [VisitController::class, 'index']);
            Route::get('visits/{visit}', [VisitController::class, 'show']);
        });
        Route::middleware('role:Owner')->get('rfid-cards', [RfidController::class, 'globalIndex']);
        Route::middleware('role:Owner,Kasir')->get('rfid-cards/resolve', [RfidController::class, 'resolve']);
        Route::middleware('role:Kasir')->group(function (): void {
            Route::get('cashier/membership-packages', [MasterDataController::class, 'cashierMembershipPackages']);
            Route::get('cashier/products', [MasterDataController::class, 'cashierProducts']);
            Route::get('memberships', [MembershipPaymentController::class, 'memberships']);
            Route::post('memberships', [MembershipPaymentController::class, 'storeMembership']);
            Route::get('memberships/{membership}', [MembershipPaymentController::class, 'membership']);
            Route::get('members/{member}/memberships', [MembershipPaymentController::class, 'memberHistory']);
            Route::get('payments', [MembershipPaymentController::class, 'payments']);
            Route::post('payments', [MembershipPaymentController::class, 'storePayment']);
            Route::get('payments/{payment}', [MembershipPaymentController::class, 'payment']);
            Route::post('payments/{payment}/proof', [MembershipPaymentController::class, 'proof']);
            Route::post('payments/{payment}/confirm', [MembershipPaymentController::class, 'confirm']);
            Route::post('payments/{payment}/cancel', [MembershipPaymentController::class, 'cancel']);
            Route::get('members/{member}/payments', [MembershipPaymentController::class, 'memberPayments']);
            Route::get('sales', [SalesController::class, 'sales']);
            Route::post('sales', [SalesController::class, 'store']);
            Route::get('sales/{sale}', [SalesController::class, 'sale']);
            Route::post('sales/{sale}/proof', [SalesController::class, 'proof']);
            Route::post('sales/{sale}/confirm', [SalesController::class, 'confirm']);
            Route::post('sales/{sale}/cancel', [SalesController::class, 'cancel']);
            Route::get('members/{member}/rfid-cards', [RfidController::class, 'index']);
            Route::post('members/{member}/rfid-cards', [RfidController::class, 'store']);
            Route::get('rfid-cards/{rfidCard}', [RfidController::class, 'show']);
            Route::post('member-checkins', [MemberCheckinController::class, 'store']);
            Route::get('member-checkins/preview', [MemberCheckinController::class, 'preview']);
            Route::get('member-checkins', [MemberCheckinController::class, 'index']);
            Route::get('members/{member}/checkins', [MemberCheckinController::class, 'member']);
            Route::post('visits', [VisitController::class, 'store']);
            Route::post('visits/{visit}/proof', [VisitController::class, 'proof']);
            Route::post('visits/{visit}/confirm', [VisitController::class, 'confirm']);
            Route::post('visits/{visit}/cancel', [VisitController::class, 'cancel']);
        });
        Route::middleware('role:Admin,Owner')->group(function (): void {
            Route::get('stok-awal', [InventoryPurchasingController::class, 'openings']);
            Route::get('stok-awal/{stock}', [InventoryPurchasingController::class, 'openingDetail']);
        });
        Route::middleware('role:Admin,Owner')->group(function (): void {
            Route::get('permintaan-pembelian', [InventoryPurchasingController::class, 'requests']);
            Route::get('permintaan-pembelian/{request}', [InventoryPurchasingController::class, 'request']);
            Route::get('permintaan-pembelian/{request}/documents/{type}', [InventoryPurchasingController::class, 'requestDocument'])->whereIn('type', ['request', 'approval']);
        });
        Route::middleware('role:Admin')->group(function (): void {
            Route::post('permintaan-pembelian', [InventoryPurchasingController::class, 'storeRequest']);
            Route::put('permintaan-pembelian/{request}', [InventoryPurchasingController::class, 'updateRequest']);
        });
        Route::middleware('role:Admin,Owner')->group(function (): void {
            Route::get('pembelian-stok', [InventoryPurchasingController::class, 'purchases']);
            Route::get('pembelian-stok/{purchase}', [InventoryPurchasingController::class, 'purchase']);
            Route::get('pembelian-stok/{purchase}/documents/{type}', [InventoryPurchasingController::class, 'document']);
        });

        Route::middleware('role:Admin,Owner')->group(function (): void {
            Route::get('penerimaan-pembelian', [InventoryPurchasingController::class, 'receipts']);
            Route::get('penerimaan-pembelian/{receipt}', [InventoryPurchasingController::class, 'receiptDetail']);
        });

        Route::middleware('role:Admin')->group(function (): void {
            Route::post('pembelian-stok', [InventoryPurchasingController::class, 'storePurchase']);
            Route::put('pembelian-stok/{purchase}', [InventoryPurchasingController::class, 'updatePurchase']);
            Route::post('pembelian-stok/{purchase}/confirm', [InventoryPurchasingController::class, 'confirmPurchase']);
            Route::post('pembelian-stok/{purchase}/cancel', [InventoryPurchasingController::class, 'cancelPurchase']);
            Route::post('pembelian-stok/{purchase}/pay', [InventoryPurchasingController::class, 'payPurchase']);
            Route::post('pembelian-stok/{purchase}/documents/{type}', [InventoryPurchasingController::class, 'uploadDocument']);
            Route::post('pembelian-stok/{purchase}/penerimaan', [InventoryPurchasingController::class, 'receipt']);
        });
        Route::middleware('role:Admin')->group(function (): void {
            Route::post('stok-awal', [InventoryPurchasingController::class, 'opening']);
            Route::put('stok-awal/{stock}', [InventoryPurchasingController::class, 'updateOpening']);
            Route::delete('stok-awal/{stock}', [InventoryPurchasingController::class, 'deleteOpening']);
            Route::post('stok-awal/{stock}/post', [InventoryPurchasingController::class, 'postOpening']);
        });
        Route::middleware('role:Owner')->group(function (): void {
            Route::post('permintaan-pembelian/{request}/keputusan', [InventoryPurchasingController::class, 'decide']);
            Route::prefix('reports')->group(function (): void {
                Route::get('purchases', [PurchasingReportController::class, 'index'])->name('reports.purchases.index');
                Route::get('purchases/export/{format}', [PurchasingReportController::class, 'export'])->whereIn('format', ['pdf', 'xlsx'])->name('reports.purchases.export');
                Route::get('purchases/{purchase}', [PurchasingReportController::class, 'show'])->name('reports.purchases.show');
                Route::get('receipts', [InventoryPurchasingController::class, 'reportReceipts'])->name('reports.receipts.index');
            });
            Route::prefix('reports')->group(function (): void {
                Route::get('membership', [ReportModuleController::class, 'membership']);
                Route::get('checkins', [ReportModuleController::class, 'checkins']);
                Route::get('inventory', [ReportModuleController::class, 'inventory']);
                Route::get('{module}/export/{format}', [ReportModuleController::class, 'export'])->whereIn('module', ['membership', 'checkins', 'inventory'])->whereIn('format', ['pdf', 'xlsx']);
                Route::get('summary', [ReportingController::class, 'summary']);
                Route::get('trends', [ReportingController::class, 'trend']);
                Route::get('comparison', [ReportingController::class, 'comparison']);
                Route::get('products', [ReportingController::class, 'products']);
                Route::get('payment-methods', [ReportingController::class, 'paymentMethods']);
                Route::get('transactions', [ReportingController::class, 'transactions']);
                Route::get('sales/export/{format}', [ReportingController::class, 'export'])->whereIn('format', ['pdf', 'xlsx']);
                Route::get('exports', [ReportingController::class, 'exportHistory']);
            });
        });
        Route::middleware('role:Owner,Kasir')->get('reports/payment-proofs/{category}/{id}', [ReportingController::class, 'paymentProof'])
            ->whereIn('category', ['sales', 'membership'])->whereNumber('id');
        Route::middleware('role:Owner,Kasir')->group(function (): void {
            Route::get('reports/payment-proofs/visits/{id}', [ReportingController::class, 'visitPaymentProof'])
                ->whereNumber('id');
        });
    });
});
