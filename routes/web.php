<?php

use App\Http\Controllers\Web\CheckoutController;
use App\Http\Controllers\Web\PanelController;
use App\Models\Product;
use Illuminate\Support\Facades\Route;

// =========================================================================
// 1. ZONA PÚBLICA: Landing Comercial y Autenticación (Login / Registro)
// =========================================================================
Route::get('/', function () {
    return view('welcome');
});

// Rutas de Autenticación Web (Con Rate-Limiting contra fuerza bruta)
Route::get('/login', [\App\Http\Controllers\Web\AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [\App\Http\Controllers\Web\AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/registro', [\App\Http\Controllers\Web\AuthController::class, 'showRegister'])->name('register');
Route::post('/registro', [\App\Http\Controllers\Web\AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/logout', [\App\Http\Controllers\Web\AuthController::class, 'logout'])->name('logout');

// Servir archivos del storage en cPanel con protección estricta contra path traversal, symlink escape y privacidad financiera
Route::get('/storage/{filepath}', function (string $filepath) {
    $cleanPath = ltrim(str_replace(['..', '\\', "\0"], ['', '/', ''], $filepath), '/');

    // Los comprobantes y documentos financieros (vouchers, QRs de retiro, rendiciones, liquidaciones) requieren sesión autenticada
    $protectedPrefixes = ['topups/', 'withdrawals/', 'carrier_settlements/', 'settlements/'];
    foreach ($protectedPrefixes as $prefix) {
        if (str_starts_with($cleanPath, $prefix) && !auth()->check()) {
            abort(403, 'Autenticación requerida para visualizar comprobantes financieros.');
        }
    }

    $baseDir = realpath(storage_path('app/public'));
    $fullPath = realpath(storage_path('app/public/' . $cleanPath));

    if (!$baseDir || !$fullPath || !str_starts_with($fullPath, $baseDir) || !is_file($fullPath)) {
        abort(404, 'Archivo no encontrado');
    }

    $mimeType = mime_content_type($fullPath) ?: 'application/octet-stream';
    $isPrivate = !str_starts_with($cleanPath, 'products/') && !str_starts_with($cleanPath, 'financial/');

    return response()->file($fullPath, [
        'Content-Type'           => $mimeType,
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control'          => $isPrivate ? 'private, no-store, max-age=0' : 'public, max-age=86400',
    ]);
})->where('filepath', '.*')->name('storage.public.file');

// Descarga de Plantilla Oficial de Carga Masiva (Excel / CSV)
Route::get('/products/template/download', [\App\Http\Controllers\Api\ProductController::class, 'downloadTemplate'])->name('products.template.download');

// =========================================================================
// 2. ZONA PROTEGIDA ZERO-TRUST: Requiere Usuario Registrado y Autenticado
// =========================================================================
Route::middleware(['auth'])->group(function () {

    // Catálogo Mayorista de Productos (Megabodega Nacional — 1 producto único con stock en N almacenes)
    Route::get('/catalogo', function (\Illuminate\Http\Request $request) {
        $authUser = $request->user();
        $isAdmin = $authUser && ($authUser->isTenantAdmin() || $authUser->isSuperAdmin());
        $visibilityCol = ($authUser && $authUser->role === 'dropshipper') ? 'visible_sellers' : 'visible_public';

        $rawProducts = Product::with([
                'category',
                'provider',
                'warehouseInventories' => function ($q) use ($isAdmin, $visibilityCol) {
                    $q->whereHas('warehouse', fn ($wq) => $wq->where('is_active', true));
                    if (!$isAdmin) {
                        $q->where($visibilityCol, true);
                    }
                    $q->with('warehouse')->orderByDesc('stock_available');
                },
            ])
            ->visibleInCatalog($authUser)
            ->latest()
            ->get();

        // Consolidación garantizada: 1 sola tarjeta por producto único aunque existan filas duplicadas previas en BD
        $products = \App\Services\Inventory\ProductCatalogConsolidator::consolidate($rawProducts);

        $categories = \App\Models\Category::withCount([
                'products' => fn ($q) => $q->where('status', 'published')->where('is_cod_available', true),
            ])
            ->orderBy('name')
            ->get();

        $warehouses = \App\Models\Warehouse::where('is_active', true)
            ->orderBy('department')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'department', 'city', 'provider_id']);

        $departments = $warehouses
            ->pluck('department')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('catalog', compact('products', 'categories', 'warehouses', 'departments'));
    })->name('catalog');

    // =========================================================================
    // MÓDULO ALMACENES — CRUD + Productos + Visibilidad + Reservas de Stock
    // =========================================================================
    Route::prefix('warehouses')->name('warehouses.')->group(function () {
        Route::get('/',                                             [\App\Http\Controllers\Web\WarehouseController::class, 'index'])               ->name('index');
        Route::post('/',                                            [\App\Http\Controllers\Web\WarehouseController::class, 'store'])               ->name('store');
        Route::put('/{id}',                                         [\App\Http\Controllers\Web\WarehouseController::class, 'update'])              ->name('update');
        Route::delete('/{id}',                                      [\App\Http\Controllers\Web\WarehouseController::class, 'destroy'])             ->name('destroy');

        // Productos e inventario del almacén
        Route::get('/{id}/products',                                [\App\Http\Controllers\Web\WarehouseController::class, 'products'])            ->name('products');
        Route::post('/{id}/products/assign',                        [\App\Http\Controllers\Web\WarehouseController::class, 'assignProducts'])      ->name('products.assign');

        // Visibilidad por almacén (individual y lote)
        Route::patch('/{warehouseId}/products/{inventoryId}/visibility', [\App\Http\Controllers\Web\WarehouseController::class, 'toggleVisibility'])  ->name('visibility');
        Route::patch('/{warehouseId}/products/batch-visibility',    [\App\Http\Controllers\Web\WarehouseController::class, 'batchToggleVisibility'])->name('batch.visibility');

        // Reservas de stock para vendedores
        Route::get('/{id}/reserves',                                [\App\Http\Controllers\Web\WarehouseController::class, 'reserves'])            ->name('reserves');
        Route::post('/{id}/reserves',                               [\App\Http\Controllers\Web\WarehouseController::class, 'storeReserve'])        ->name('reserves.store');
        Route::patch('/{warehouseId}/reserves/{reserveId}/release', [\App\Http\Controllers\Web\WarehouseController::class, 'releaseReserve'])      ->name('reserves.release');
    });

    // =========================================================================
    // MÓDULO RED COMERCIAL (Vendedores & Clientes del Proveedor + Reservas)
    // =========================================================================
    Route::prefix('provider/network')->name('provider.network.')->group(function () {
        Route::get('/sellers',               [\App\Http\Controllers\Web\ProviderNetworkController::class, 'sellers'])        ->name('sellers');
        Route::get('/customers',             [\App\Http\Controllers\Web\ProviderNetworkController::class, 'customers'])      ->name('customers');
        Route::post('/customers',            [\App\Http\Controllers\Web\ProviderNetworkController::class, 'storeCustomer'])  ->name('customers.store');
        Route::get('/reserves',              [\App\Http\Controllers\Web\ProviderNetworkController::class, 'reserves'])       ->name('reserves');
        Route::post('/reserves',             [\App\Http\Controllers\Web\ProviderNetworkController::class, 'storeReserve'])   ->name('reserves.store');
        Route::patch('/reserves/{id}/release', [\App\Http\Controllers\Web\ProviderNetworkController::class, 'releaseReserve'])->name('reserves.release');
    });

    // Exportación de Kardex del Proveedor (CSV con UTF-8 BOM para Excel)
    Route::get('/panel/proveedor/kardex/export', [\App\Http\Controllers\Web\PanelController::class, 'exportProviderKardex'])->name('provider.kardex.export');

    // Reportes de Métricas, Flujo de Ventas, Valorado y Rotación del Proveedor
    Route::get('/panel/proveedor/reports/metrics', [\App\Http\Controllers\Web\PanelController::class, 'providerMetricsJson'])->name('provider.reports.metrics');
    Route::get('/panel/proveedor/reports/export', [\App\Http\Controllers\Web\PanelController::class, 'exportProviderMetrics'])->name('provider.reports.export');

    // =========================================================================
    // MÓDULO REPORTES DEDICADO — /reportes (nueva sección con menú propio)
    // =========================================================================
    Route::prefix('reportes')->name('reportes.')->group(function () {
        Route::get('/',                   [\App\Http\Controllers\Web\ReportesController::class, 'index'])              ->name('index');
        Route::get('/metricas',          [\App\Http\Controllers\Web\ReportesController::class, 'providerMetricsJson'])->name('metricas');
        Route::get('/exportar',          [\App\Http\Controllers\Web\ReportesController::class, 'exportProveedor'])    ->name('exportar');
        Route::get('/proveedor',          [\App\Http\Controllers\Web\ReportesController::class, 'proveedor'])          ->name('proveedor');
        Route::get('/proveedor/metricas', [\App\Http\Controllers\Web\ReportesController::class, 'providerMetricsJson'])->name('proveedor.metricas');
        Route::get('/proveedor/exportar', [\App\Http\Controllers\Web\ReportesController::class, 'exportProveedor'])    ->name('proveedor.exportar');
    });

    // =========================================================================
    // NUEVA RUTA REPORTE COMERCIAL ADAPTATIVO — /reporte
    // =========================================================================
    Route::get('/reporte',        [\App\Http\Controllers\Web\CommercialReportController::class, 'index'])   ->name('reporte.index');
    Route::get('/reporte/data',   [\App\Http\Controllers\Web\CommercialReportController::class, 'dataJson'])->name('reporte.data');
    Route::get('/reporte/export', [\App\Http\Controllers\Web\CommercialReportController::class, 'exportCsv'])->name('reporte.export');

    // CRUD Web de Categorías y Creación de Productos (Sesión Web directa para Panel Proveedor / Admin)
    Route::post('/products/bulk-upload', [\App\Http\Controllers\Api\ProductController::class, 'bulkUpload'])->name('products.bulk.upload');
    Route::get('/products/{id}/warehouses', [\App\Http\Controllers\Api\ProductController::class, 'warehouses'])->name('products.warehouses.index');
    Route::post('/products/{id}/warehouses/sync', [\App\Http\Controllers\Api\ProductController::class, 'syncWarehouses'])->name('products.warehouses.sync');
    Route::post('/products/{id}/warehouses/reassign', [\App\Http\Controllers\Api\ProductController::class, 'reassignWarehouse'])->name('products.warehouses.reassign');
    Route::delete('/products/{id}/warehouses/{warehouseId}', [\App\Http\Controllers\Api\ProductController::class, 'detachWarehouse'])->name('products.warehouses.detach');
    Route::get('/products/{id}', [\App\Http\Controllers\Api\ProductController::class, 'show'])->name('products.show.web');
    Route::post('/products', [\App\Http\Controllers\Api\ProductController::class, 'store'])->name('products.store.web');
    Route::post('/products/{id}', [\App\Http\Controllers\Api\ProductController::class, 'update'])->name('products.update.post.web');
    Route::match(['put', 'patch'], '/products/{id}', [\App\Http\Controllers\Api\ProductController::class, 'update'])->name('products.update.web');
    Route::delete('/products/{id}', [\App\Http\Controllers\Api\ProductController::class, 'destroy'])->name('products.destroy.web');
    Route::post('/inventory/transfer', [\App\Http\Controllers\Api\InventoryController::class, 'transfer'])->name('inventory.transfer.web');
    Route::post('/inventory/alerts', [\App\Http\Controllers\Api\InventoryController::class, 'setAlert'])->name('inventory.alerts.web');
    Route::get('/categories', [\App\Http\Controllers\Api\CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [\App\Http\Controllers\Api\CategoryController::class, 'store'])->name('categories.store');
    Route::match(['put', 'patch'], '/categories/{id}', [\App\Http\Controllers\Api\CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{id}', [\App\Http\Controllers\Api\CategoryController::class, 'destroy'])->name('categories.destroy');

    // Checkout Demo COD + QR
    Route::get('/checkout-demo', [CheckoutController::class, 'index'])->name('checkout.demo');

    // Paneles de usuario por rol
    Route::get('/panel/dropshipper', [PanelController::class, 'dropshipper'])->name('panel.dropshipper');
    Route::get('/panel/proveedor', [PanelController::class, 'proveedor'])->name('panel.proveedor');
    Route::middleware(['admin'])->group(function () {
        Route::get('/panel/admin', [PanelController::class, 'admin'])->name('panel.admin');
    });
    Route::get('/panel/carrier', [PanelController::class, 'carrier'])->name('panel.carrier');
    Route::get('/panel/carrier/reportes', [\App\Http\Controllers\Web\CarrierReportController::class, 'index'])->name('carrier.reportes');
    Route::get('/panel/carrier/reportes/data', [\App\Http\Controllers\Web\CarrierReportController::class, 'dataJson'])->name('carrier.reportes.data');
    Route::get('/panel/carrier/reportes/export', [\App\Http\Controllers\Web\CarrierReportController::class, 'exportCsv'])->name('carrier.reportes.export');
    Route::get('/panel/fulfillment', [PanelController::class, 'fulfillment'])->name('panel.fulfillment');

    // Actualización de estado de pedidos vía sesión Web (Panel Proveedor / Admin / Carrier)
    Route::match(['put', 'patch', 'post'], '/orders/{id}/status', [\App\Http\Controllers\Api\OrderStatusController::class, 'update'])->name('orders.status.web');

    // Impresión de Rótulos, Etiquetas Térmicas (Zebra 4x6 / A6) y Notas de Entrega
    Route::get('/orders/{id}/label', [\App\Http\Controllers\Web\ShippingLabelController::class, 'show'])->name('orders.label');
    Route::get('/orders/{id}/delivery-note', [\App\Http\Controllers\Web\ShippingLabelController::class, 'deliveryNote'])->name('orders.delivery_note');
    Route::get('/orders/labels/batch', [\App\Http\Controllers\Web\ShippingLabelController::class, 'batch'])->name('orders.labels.batch');

    // Kardex Global de Inventario y Trazabilidad (Exclusivo Administrador del Sistema)
    Route::middleware(['admin'])->prefix('panel/admin/kardex')->name('admin.kardex.')->group(function () {
        Route::get('/',        [\App\Http\Controllers\Web\Admin\KardexController::class, 'index']) ->name('index');
        Route::post('/adjust', [\App\Http\Controllers\Web\Admin\KardexController::class, 'adjust'])->name('adjust');
        Route::get('/export',  [\App\Http\Controllers\Web\Admin\KardexController::class, 'export'])->name('export');
    });

    // Historial y Validación de Solicitudes de Recarga y Retiro (Ruta y Menú Independiente Administrador)
    Route::middleware(['admin'])->prefix('admin/recargas')->name('admin.recargas.')->group(function () {
        Route::get('/',                          [\App\Http\Controllers\Web\Admin\TopupManagementController::class, 'index'])            ->name('index');
        Route::post('/{id}/approve',             [\App\Http\Controllers\Web\Admin\TopupManagementController::class, 'approve'])          ->name('approve');
        Route::post('/{id}/reject',              [\App\Http\Controllers\Web\Admin\TopupManagementController::class, 'reject'])           ->name('reject');
        Route::post('/withdrawals/{id}/approve', [\App\Http\Controllers\Web\Admin\TopupManagementController::class, 'approveWithdrawal'])->name('withdrawals.approve');
        Route::post('/withdrawals/{id}/reject',  [\App\Http\Controllers\Web\Admin\TopupManagementController::class, 'rejectWithdrawal']) ->name('withdrawals.reject');
        Route::post('/settings',                 [\App\Http\Controllers\Web\Admin\TopupManagementController::class, 'updateSettings'])   ->name('settings.update');
    });

    // Gestión de Transportadoras & Coberturas COD Bolivia (Administración Central)
    Route::middleware(['admin'])->prefix('admin/carriers')->name('admin.carriers.')->group(function () {
        Route::get('/',                          [\App\Http\Controllers\Web\Admin\CarrierManagementController::class, 'index'])          ->name('index');
        Route::post('/',                         [\App\Http\Controllers\Web\Admin\CarrierManagementController::class, 'store'])          ->name('store');
        Route::put('/{id}',                      [\App\Http\Controllers\Web\Admin\CarrierManagementController::class, 'update'])         ->name('update');
        Route::post('/{id}/toggle-status',       [\App\Http\Controllers\Web\Admin\CarrierManagementController::class, 'toggleStatus'])   ->name('toggle_status');
        Route::post('/{id}/coverages',           [\App\Http\Controllers\Web\Admin\CarrierManagementController::class, 'storeCoverage'])  ->name('coverages.store');
        Route::delete('/coverages/{coverageId}', [\App\Http\Controllers\Web\Admin\CarrierManagementController::class, 'deleteCoverage']) ->name('coverages.delete');
    });

    // Configuración Manual o Sincronización de Tipo de Cambio BCB (Admin Exclusivo)
    Route::middleware(['admin'])->group(function () {
        Route::post('/panel/admin/exchange-rate', [PanelController::class, 'updateExchangeRate'])->name('admin.exchange-rate.update');
        Route::post('/panel/admin/purge-records', [PanelController::class, 'purgeRecordsWeb'])->name('admin.purge-records');
        Route::post('/panel/admin/deduplicate-products', [PanelController::class, 'deduplicateProductsWeb'])->name('admin.deduplicate-products');
    });

    // Liquidaciones Bancarias Bolivia (Exclusivo Admin)
    Route::middleware(['admin'])->prefix('settlements')->name('settlements.')->group(function () {
        Route::get('/',                [\App\Http\Controllers\Web\BankSettlementController::class, 'index'])    ->name('index');
        Route::post('/',               [\App\Http\Controllers\Web\BankSettlementController::class, 'store'])    ->name('store');
        Route::get('/{id}',            [\App\Http\Controllers\Web\BankSettlementController::class, 'show'])     ->name('show');
        Route::patch('/{id}/process',  [\App\Http\Controllers\Web\BankSettlementController::class, 'markProcessing'])->name('processing');
        Route::patch('/{id}/complete', [\App\Http\Controllers\Web\BankSettlementController::class, 'complete']) ->name('complete');
        Route::delete('/{id}/reject',  [\App\Http\Controllers\Web\BankSettlementController::class, 'reject'])   ->name('reject');
    });

    // =========================================================================
    // MÓDULO FINTECH DROPANA: BILLETERAS, RECARGAS QR, RENDICIONES Y RETIROS
    // =========================================================================
    // Operaciones de Usuario (Vendedor / Proveedor / Courier)
    Route::post('/wallet/topups',              [\App\Http\Controllers\Web\FintechWalletController::class, 'submitTopup'])              ->name('wallet.topup.store');
    Route::post('/wallet/withdraw',            [\App\Http\Controllers\Web\FintechWalletController::class, 'submitWithdrawal'])         ->name('wallet.withdraw');
    Route::post('/wallet/withdrawals',         [\App\Http\Controllers\Web\FintechWalletController::class, 'submitWithdrawal'])         ->name('wallet.withdraw.store');
    Route::post('/carrier/settlements',        [\App\Http\Controllers\Web\FintechWalletController::class, 'submitCarrierSettlement']) ->name('carrier.settlements.store');

    // Operaciones de Administración Central (Aprobaciones & Comisiones Dropana 5 Bs) - Exclusivo Admin
    Route::middleware(['admin'])->prefix('admin/fintech')->name('admin.fintech.')->group(function () {
        Route::post('/topups/{id}/approve',              [\App\Http\Controllers\Web\FintechWalletController::class, 'approveTopup'])             ->name('topups.approve');
        Route::post('/topups/{id}/reject',               [\App\Http\Controllers\Web\FintechWalletController::class, 'rejectTopup'])              ->name('topups.reject');
        Route::post('/carrier-settlements/{id}/approve', [\App\Http\Controllers\Web\FintechWalletController::class, 'approveCarrierSettlement']) ->name('carrier_settlements.approve');
        Route::post('/carrier-settlements/{id}/reject',  [\App\Http\Controllers\Web\FintechWalletController::class, 'rejectCarrierSettlement'])  ->name('carrier_settlements.reject');
        Route::post('/settings',                         [\App\Http\Controllers\Web\FintechWalletController::class, 'updateFinancialSettings'])  ->name('settings.update');
    });

    // Reportes & Analytics Dashboard (Exclusivo Admin)
    Route::middleware(['admin'])->prefix('reports')->name('reports.')->group(function () {
        Route::get('/',                      [\App\Http\Controllers\Web\ReportController::class, 'index'])          ->name('index');
        Route::get('/api/daily-series',       [\App\Http\Controllers\Web\ReportController::class, 'dailySeriesJson'])->name('api.daily');
        Route::get('/api/kpis',               [\App\Http\Controllers\Web\ReportController::class, 'kpisJson'])       ->name('api.kpis');
    });

    // Logística Inversa & Devoluciones COD (Reverse Logistics)
    Route::prefix('returns')->name('returns.')->group(function () {
        Route::get('/',                       [\App\Http\Controllers\Web\ReturnsManagementController::class, 'index'])        ->name('index');
        Route::post('/{id}/novedad',          [\App\Http\Controllers\Web\ReturnsManagementController::class, 'recordNovedad'])->name('novedad');
        Route::post('/{id}/reschedule',       [\App\Http\Controllers\Web\ReturnsManagementController::class, 'reschedule'])   ->name('reschedule');
        Route::post('/{id}/process',          [\App\Http\Controllers\Web\ReturnsManagementController::class, 'processReturn'])->name('process');
    });

    // Notificaciones WhatsApp Transaccionales (Bolivia +591)
    Route::prefix('notifications/whatsapp')->name('notifications.whatsapp.')->group(function () {
        Route::get('/',                   [\App\Http\Controllers\Web\WhatsAppNotificationController::class, 'index'])  ->name('index');
        Route::post('/{orderId}/send',    [\App\Http\Controllers\Web\WhatsAppNotificationController::class, 'send'])   ->name('send');
        Route::get('/{orderId}/link',     [\App\Http\Controllers\Web\WhatsAppNotificationController::class, 'getLink'])->name('link');
    });

    // Cobro QR/Efectivo en Campo para el Repartidor
    Route::get('/carrier/cobro', [PanelController::class, 'carrierCobro'])->name('carrier.cobro');
    Route::get('/carrier/cobro/{guide}', [PanelController::class, 'carrierCobro'])->name('carrier.cobro.guide');

    // Tracking de pedidos, Soporte y Almacenes (Internos tras autenticación)
    Route::get('/tracking', function () {
        return view('tracking');
    })->name('tracking.index');

    Route::get('/tracking/{guide}', function (string $guide) {
        return view('tracking', ['prefillGuide' => $guide]);
    })->name('tracking.show');

    Route::get('/soporte', function () {
        return view('soporte');
    })->name('soporte');

    Route::get('/contactenos', function () {
        return view('contactenos');
    })->name('contactenos');
});


