<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\ProductCatalogConsolidator;
use App\Services\Inventory\ProductWarehouseAssignmentService;
use App\Services\ProductBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class ProductController extends Controller
{
    /**
     * Listado del Catálogo General / Megabodega para Dropshippers.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::with([
                'category',
                'provider:id,name,company_or_store_name',
                'warehouseInventories' => fn ($q) => $q->whereHas('warehouse', fn ($wq) => $wq->where('is_active', true))->with('warehouse'),
            ])
            ->where('status', 'published');

        // Filtro por categoría
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Filtro por proveedor
        if ($request->filled('provider_id')) {
            $query->where('provider_id', $request->provider_id);
        }

        // Filtro por almacén específico
        if ($request->filled('warehouse_id')) {
            $onlyInStock = filter_var($request->input('in_stock', false), FILTER_VALIDATE_BOOLEAN);
            $query->inWarehouse((string) $request->warehouse_id, $onlyInStock);
        }

        // Filtro por departamento/ciudad (corregido: stock_available se consulta en warehouse_inventories)
        if ($request->filled('department')) {
            $onlyInStock = filter_var($request->input('in_stock', true), FILTER_VALIDATE_BOOLEAN);
            $query->inDepartment((string) $request->department, $onlyInStock);
        } elseif (filter_var($request->input('in_stock', false), FILTER_VALIDATE_BOOLEAN) && !$request->filled('warehouse_id')) {
            $query->whereHas('warehouseInventories', function ($q) {
                $q->where('stock_available', '>', 0)
                  ->whereHas('warehouse', fn ($wq) => $wq->where('is_active', true));
            });
        }

        // Búsqueda por nombre, SKU o código interno
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('internal_code', 'like', "%{$search}%");
            });
        }

        $products = $query->paginate($request->input('per_page', 15));

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->canSeeWholesaleCost($authUser)) {
            $products->getCollection()->each->makeHidden(['cost_price_bob']);
        }

        return response()->json([
            'status' => 'success',
            'data' => $products,
        ]);
    }

    /**
     * Detalle de un producto con desglose de inventario por bodega.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $product = Product::with(['category', 'provider:id,name,company_or_store_name', 'warehouseInventories.warehouse'])
            ->findOrFail($id);

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->canSeeWholesaleCost($authUser)) {
            $product->makeHidden(['cost_price_bob']);
        }

        return response()->json([
            'status' => 'success',
            'data' => $product,
        ]);
    }

    /**
     * Solo dropshippers, proveedores y administradores autenticados pueden ver el precio base/costo mayorista.
     */
    private function canSeeWholesaleCost(?\App\Models\User $user): bool
    {
        return $user !== null && in_array($user->role, ['dropshipper', 'provider', 'tenant_admin', 'admin', 'superadmin'], true);
    }

    /**
     * Creación de producto (Exclusivo para Proveedores).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user->isProvider() && !$user->isTenantAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Solo los proveedores mayoristas o administradores pueden publicar productos.',
            ], 403);
        }

        // Normalizar booleanos que llegan como string ("true" / "false") desde FormData multipart
        if ($request->has('is_cod_available')) {
            $request->merge([
                'is_cod_available' => filter_var($request->input('is_cod_available'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            ]);
        }

        // Normalizar warehouse_assignments en caso de venir como JSON string desde multipart FormData
        if ($request->has('warehouse_assignments') && is_string($request->input('warehouse_assignments'))) {
            $decodedAssignments = json_decode($request->input('warehouse_assignments'), true);
            $request->merge(['warehouse_assignments' => is_array($decodedAssignments) ? $decodedAssignments : []]);
        }

        // Normalizar max_price_bob vacío a null (FormData envía cadena vacía)
        if ($request->has('max_price_bob') && trim((string) $request->input('max_price_bob')) === '') {
            $request->merge(['max_price_bob' => null]);
        }

        $tenantId = $user->tenant_id ?? \App\Models\Tenant::value('id');

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:200',
            'sku' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products', 'sku')->where('tenant_id', $tenantId),
            ],
            'description' => 'nullable|string',
            'cost_price_bob' => 'required|numeric|min:1',
            'suggested_price_bob' => 'required|numeric|gt:cost_price_bob',
            'min_price_bob' => 'required|numeric|gte:cost_price_bob',
            'max_price_bob' => 'nullable|numeric|gte:min_price_bob',
            'weight_kg' => 'nullable|numeric|min:0.01',
            'images' => 'nullable|array',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'image_url' => 'nullable|string|max:500',
            'is_cod_available' => 'nullable|boolean',
            'initial_warehouse_id' => 'nullable|exists:warehouses,id',
            'initial_stock' => 'nullable|integer|min:0',
            'warehouse_assignments' => 'nullable|array',
            'warehouse_assignments.*.warehouse_id' => 'required_with:warehouse_assignments|exists:warehouses,id',
            'warehouse_assignments.*.stock' => 'nullable|integer|min:0',
            'warehouse_assignments.*.stock_physical' => 'nullable|integer|min:0',
            'warehouse_assignments.*.visible_public' => 'nullable|boolean',
            'warehouse_assignments.*.visible_sellers' => 'nullable|boolean',
            'attributes' => 'nullable',
        ], [
            'sku.unique' => 'Ya existe un producto con este SKU en el catálogo. Para distribuirlo en otros almacenes sin duplicar imágenes, usa la opción "Asignar Almacenes" sobre el producto existente.',
            'max_price_bob.gte' => 'El precio máximo recomendado no puede ser menor al precio mínimo de venta.',
        ]);

        // Normalizar attributes en caso de que llegue como JSON string desde multipart FormData
        if ($request->has('attributes')) {
            $rawAttrs = $request->input('attributes');
            if (is_string($rawAttrs)) {
                $decoded = json_decode($rawAttrs, true);
                $validated['attributes'] = is_array($decoded) ? $decoded : null;
            } elseif (is_array($rawAttrs)) {
                $validated['attributes'] = $rawAttrs;
            }
        }

        $initialWarehouseId = $validated['initial_warehouse_id'] ?? null;
        $initialStock = (int) ($validated['initial_stock'] ?? 0);
        $warehouseAssignments = $validated['warehouse_assignments'] ?? [];
        unset($validated['initial_warehouse_id'], $validated['initial_stock'], $validated['warehouse_assignments']);

        // Consolidar lista de asignaciones (multi-almacén o legacy 1 almacén)
        if (empty($warehouseAssignments) && $initialWarehouseId) {
            $warehouseAssignments = [[
                'warehouse_id' => $initialWarehouseId,
                'stock'        => $initialStock,
            ]];
        }

        // Si quien publica es tenant_admin, asignar al proveedor del primer almacén con dueño o al proveedor principal
        $providerId = $user->id;
        if (!$user->isProvider()) {
            $firstWhId = $warehouseAssignments[0]['warehouse_id'] ?? $initialWarehouseId;
            $whProviderId = $firstWhId ? Warehouse::where('id', $firstWhId)->value('provider_id') : null;
            $providerId = $whProviderId ?? \App\Models\User::where('role', 'provider')->value('id') ?? $user->id;
        }

        // Anti-duplicación por nombre normalizado: si ya existe el mismo producto, reutilizarlo y solo asignar almacenes (sin duplicar imagen)
        $incomingNameKey = ProductCatalogConsolidator::normalizeNameKey($validated['name']);
        $assignmentService = app(ProductWarehouseAssignmentService::class);
        $existingSameName = $incomingNameKey !== ''
            ? Product::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', '!=', 'archived')
                ->get()
                ->first(fn (Product $p) => ProductCatalogConsolidator::normalizeNameKey($p->name) === $incomingNameKey)
            : null;

        if ($existingSameName) {
            if (!$assignmentService->canManageProduct($user, $existingSameName)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => "Ya existe un producto llamado \"{$existingSameName->name}\" en el catálogo. Usa otro nombre distinto o gestiona tus productos propios.",
                ], 422);
            }

            // Si el producto existente no tenía imagen, guardar la nueva; si ya tiene, NO duplicar archivo físico
            if (empty($existingSameName->images) && ($request->hasFile('image') || $request->filled('image_url'))) {
                $newImgs = [];
                if ($request->hasFile('image')) {
                    $path = $request->file('image')->store('products', 'public');
                    $newImgs[] = '/storage/' . $path;
                } elseif ($request->filled('image_url')) {
                    $newImgs[] = $request->input('image_url');
                }
                if (!empty($newImgs)) {
                    $existingSameName->update(['images' => $newImgs]);
                }
            }

            if (!empty($warehouseAssignments)) {
                try {
                    $assignmentService->assignToWarehouses($existingSameName, $warehouseAssignments, $user);
                } catch (\Throwable $e) {
                    return response()->json([
                        'status'  => 'error',
                        'message' => $e->getMessage(),
                    ], 422);
                }
            }

            return response()->json([
                'status'          => 'success',
                'reused_existing' => true,
                'message'         => "El producto \"{$existingSameName->name}\" ya existía. Se asignaron los almacenes seleccionados al producto único sin duplicar ficha ni imágenes.",
                'data'            => $existingSameName->fresh(['warehouseInventories.warehouse']),
            ], 200);
        }

        $images = $validated['images'] ?? [];

        // Procesar subida de imagen física si se adjuntó
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            $images[] = '/storage/' . $path;
        } elseif ($request->filled('image_url')) {
            $images[] = $request->input('image_url');
        }

        $validated['images'] = !empty($images) ? $images : null;
        unset($validated['image'], $validated['image_url']);

        $validated['provider_id'] = $providerId;
        $validated['tenant_id'] = $tenantId;
        $validated['slug'] = \Illuminate\Support\Str::slug($validated['name']) . '-' . rand(1000, 9999);
        $validated['status'] = 'published';
        $validated['is_cod_available'] = $validated['is_cod_available'] ?? true;

        $product = Product::create($validated);

        if (!empty($warehouseAssignments)) {
            try {
                $assignmentService->assignToWarehouses($product, $warehouseAssignments, $user);
            } catch (\Throwable $e) {
                $product->delete();
                return response()->json([
                    'status'  => 'error',
                    'message' => $e->getMessage(),
                ], 422);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Producto publicado en el catálogo mayorista con éxito.',
            'data' => $product->load('warehouseInventories.warehouse'),
        ], 201);
    }

    /**
     * Actualizar producto existente (Proveedor dueño o Admin).
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isProvider() && !$user->isTenantAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'No tienes permisos para modificar productos.',
            ], 403);
        }

        $product = Product::withoutGlobalScopes()->findOrFail($id);

        if (!$user->isTenantAdmin() && $product->provider_id !== $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Solo puedes modificar productos de tu propiedad.',
            ], 403);
        }

        if ($request->has('is_cod_available')) {
            $request->merge([
                'is_cod_available' => filter_var($request->input('is_cod_available'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            ]);
        }

        if ($request->has('max_price_bob') && trim((string) $request->input('max_price_bob')) === '') {
            $request->merge(['max_price_bob' => null]);
        }

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:200',
            'sku' => [
                'required',
                'string',
                'max:50',
                Rule::unique('products', 'sku')->where('tenant_id', $product->tenant_id)->ignore($product->id),
            ],
            'description' => 'nullable|string',
            'cost_price_bob' => 'required|numeric|min:1',
            'suggested_price_bob' => 'required|numeric|gt:cost_price_bob',
            'min_price_bob' => 'required|numeric|gte:cost_price_bob',
            'max_price_bob' => 'nullable|numeric|gte:min_price_bob',
            'weight_kg' => 'nullable|numeric|min:0.01',
            'status' => 'nullable|in:published,draft,archived',
            'images' => 'nullable|array',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'image_url' => 'nullable|string|max:500',
            'is_cod_available' => 'nullable|boolean',
            'attributes' => 'nullable',
        ], [
            'max_price_bob.gte' => 'El precio máximo recomendado no puede ser menor al precio mínimo de venta.',
        ]);

        if (isset($validated['name']) && $product->name !== $validated['name']) {
            $validated['slug'] = Str::slug($validated['name']) . '-' . rand(1000, 9999);
        }

        if ($request->has('attributes')) {
            $rawAttrs = $request->input('attributes');
            if (is_string($rawAttrs)) {
                $decoded = json_decode($rawAttrs, true);
                $validated['attributes'] = is_array($decoded) ? $decoded : null;
            } elseif (is_array($rawAttrs)) {
                $validated['attributes'] = $rawAttrs;
            }
        }

        $images = $product->images ?? [];
        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            $images = ['/storage/' . $path];
        } elseif ($request->filled('image_url')) {
            $images = [$request->input('image_url')];
        }

        if (!empty($images)) {
            $validated['images'] = $images;
        }
        unset($validated['image'], $validated['image_url']);

        $product->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Producto actualizado correctamente.',
            'data' => $product->fresh(['category', 'warehouseInventories.warehouse']),
        ]);
    }

    /**
     * Eliminar o despublicar producto (Proveedor dueño o Admin).
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isProvider() && !$user->isTenantAdmin())) {
            return response()->json([
                'status' => 'error',
                'message' => 'No tienes permisos para eliminar productos.',
            ], 403);
        }

        $product = Product::withoutGlobalScopes()->findOrFail($id);

        if (!$user->isTenantAdmin() && $product->provider_id !== $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Solo puedes eliminar productos de tu propiedad.',
            ], 403);
        }

        $hasOrders = \App\Models\OrderItem::where('product_id', $product->id)->exists();
        $hasKardex = \App\Models\InventoryKardex::withoutGlobalScopes()->where('product_id', $product->id)->exists();
        $hasPhysicalStock = \App\Models\WarehouseInventory::where('product_id', $product->id)->where('stock_physical', '>', 0)->exists();

        if ($hasPhysicalStock) {
            return response()->json([
                'status' => 'error',
                'message' => 'No se puede eliminar el producto porque tiene stock físico activo en bodega. Debes ajustar el inventario a 0 primero.',
            ], 422);
        }

        if ($hasOrders || $hasKardex) {
            // El producto tiene historial comercial o contable: Despublicar / Archivar para no romper el historial
            $product->update(['status' => 'archived']);
            return response()->json([
                'status' => 'success',
                'message' => 'El producto tiene historial comercial o kardex. Ha sido despublicado y archivado del catálogo para preservar los registros.',
                'action' => 'archived',
            ]);
        }

        // Si no tiene pedidos ni kardex ni stock activo, eliminar limpiamente
        $product->warehouseInventories()->delete();
        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Producto eliminado correctamente de la base de datos.',
            'action' => 'deleted',
        ]);
    }

    /**
     * Descarga la plantilla oficial para Carga Masiva (Excel / CSV).
     */
    public function downloadTemplate(Request $request, ProductBulkImportService $service)
    {
        $format = strtolower($request->query('format', 'xlsx'));
        if (!in_array($format, ['xlsx', 'csv'])) {
            $format = 'xlsx';
        }

        $fileName = 'plantilla_carga_masiva_productos_' . date('Ymd_His') . '.' . ($format === 'csv' ? 'csv' : 'xlsx');
        $mime = $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->streamDownload(function () use ($service, $format) {
            $service->streamTemplate($format);
        }, $fileName, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * Procesa la carga masiva de productos desde Excel (.xlsx/.xls) o CSV (.csv).
     */
    public function bulkUpload(Request $request, ProductBulkImportService $service): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isProvider() && !$user->isTenantAdmin())) {
            return response()->json([
                'success' => false,
                'message' => 'Solo los proveedores mayoristas o administradores pueden realizar carga masiva.',
            ], 403);
        }

        $request->validate([
            'file' => 'required|file|max:10240',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['xlsx', 'xls', 'csv', 'txt'])) {
            return response()->json([
                'success' => false,
                'message' => 'Formato no soportado. Debe ser un archivo Excel (.xlsx, .xls) o CSV (.csv).',
            ], 422);
        }

        $result = $service->processBulkUpload($file, $user);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    // =========================================================================
    // ASIGNACIÓN Y REASIGNACIÓN MULTI-ALMACÉN (SIN DUPLICAR PRODUCTO NI IMÁGENES)
    // =========================================================================

    /**
     * Retorna los almacenes actualmente asignados al producto y el catálogo de almacenes
     * elegibles según el perfil del usuario (Admin: todos; Proveedor: propios + centrales Admin).
     */
    public function warehouses(Request $request, string $id, ProductWarehouseAssignmentService $service): JsonResponse
    {
        $user = $request->user();
        $product = Product::withoutGlobalScopes()
            ->with(['category', 'provider:id,name,company_or_store_name', 'warehouseInventories.warehouse'])
            ->findOrFail($id);

        if (!$user || !$service->canManageProduct($user, $product)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No tienes permisos para gestionar los almacenes de este producto.',
            ], 403);
        }

        $eligibleWarehouses = $service->getEligibleWarehouses($user)->map(fn (Warehouse $wh) => [
            'id'          => (string) $wh->id,
            'name'        => $wh->name,
            'code'        => $wh->code,
            'department'  => $wh->department,
            'city'        => $wh->city,
            'provider_id' => $wh->provider_id,
            'is_central'  => $wh->isCentral(),
            'is_active'   => (bool) $wh->is_active,
        ]);

        $assigned = $product->warehouseInventories->map(fn ($inv) => [
            'inventory_id'    => (string) $inv->id,
            'warehouse_id'    => (string) $inv->warehouse_id,
            'warehouse_name'  => $inv->warehouse?->name ?? 'Almacén',
            'warehouse_code'  => $inv->warehouse?->code ?? '',
            'department'      => $inv->warehouse?->department ?? '',
            'city'            => $inv->warehouse?->city ?? '',
            'is_central'      => $inv->warehouse ? $inv->warehouse->isCentral() : false,
            'stock_physical'  => (int) $inv->stock_physical,
            'stock_reserved'  => (int) $inv->stock_reserved,
            'stock_available' => (int) $inv->stock_available,
            'visible_public'  => (bool) $inv->visible_public,
            'visible_sellers' => (bool) $inv->visible_sellers,
        ])->values();

        return response()->json([
            'status' => 'success',
            'data'   => [
                'product' => [
                    'id'            => (string) $product->id,
                    'name'          => $product->name,
                    'sku'           => $product->sku,
                    'internal_code' => $product->internal_code,
                    'image'         => is_array($product->images) && !empty($product->images) ? $product->images[0] : null,
                    'provider_name' => $product->provider?->company_or_store_name ?? $product->provider?->name,
                ],
                'assigned_warehouses' => $assigned,
                'eligible_warehouses' => $eligibleWarehouses,
            ],
        ]);
    }

    /**
     * Asigna o actualiza el stock y visibilidad de 1 producto único en uno o múltiples almacenes.
     */
    public function syncWarehouses(Request $request, string $id, ProductWarehouseAssignmentService $service): JsonResponse
    {
        $user = $request->user();
        $product = Product::withoutGlobalScopes()->findOrFail($id);

        if (!$user || !$service->canManageProduct($user, $product)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No tienes permisos para asignar almacenes a este producto.',
            ], 403);
        }

        $validated = $request->validate([
            'assignments'                   => 'required|array|min:1',
            'assignments.*.warehouse_id'    => 'required|exists:warehouses,id',
            'assignments.*.stock_physical'  => 'nullable|integer|min:0',
            'assignments.*.stock'           => 'nullable|integer|min:0',
            'assignments.*.visible_public'  => 'nullable|boolean',
            'assignments.*.visible_sellers' => 'nullable|boolean',
            'assignments.*.notes'           => 'nullable|string|max:255',
        ]);

        try {
            $updated = $service->assignToWarehouses($product, $validated['assignments'], $user);

            return response()->json([
                'status'  => 'success',
                'message' => count($updated) === 1
                    ? 'Asignación de almacén actualizada correctamente sin duplicar el producto.'
                    : count($updated) . ' almacenes sincronizados correctamente para este producto.',
                'data'    => $product->fresh(['warehouseInventories.warehouse']),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Reasigna un producto (y traslada su stock disponible) de un almacén origen a un almacén destino.
     */
    public function reassignWarehouse(Request $request, string $id, ProductWarehouseAssignmentService $service): JsonResponse
    {
        $user = $request->user();
        $product = Product::withoutGlobalScopes()->findOrFail($id);

        if (!$user || !$service->canManageProduct($user, $product)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No tienes permisos para reasignar almacenes de este producto.',
            ], 403);
        }

        $validated = $request->validate([
            'from_warehouse_id'      => 'required|exists:warehouses,id|different:to_warehouse_id',
            'to_warehouse_id'        => 'required|exists:warehouses,id',
            'quantity'               => 'nullable|integer|min:0',
            'detach_origin_if_empty' => 'nullable|boolean',
            'notes'                  => 'nullable|string|max:300',
        ]);

        try {
            $fromWh = Warehouse::findOrFail($validated['from_warehouse_id']);
            $toWh   = Warehouse::findOrFail($validated['to_warehouse_id']);

            $result = $service->reassignWarehouse(
                $product,
                $fromWh,
                $toWh,
                array_key_exists('quantity', $validated) && $validated['quantity'] !== null ? (int) $validated['quantity'] : null,
                (bool) ($validated['detach_origin_if_empty'] ?? false),
                $user,
                $validated['notes'] ?? null
            );

            $msg = $result['moved_quantity'] > 0
                ? "Reasignación completada: {$result['moved_quantity']} uds movidas de \"{$fromWh->name}\" a \"{$toWh->name}\"."
                : "Producto reasignado a \"{$toWh->name}\" correctamente.";

            if ($result['origin_detached']) {
                $msg .= " Se retiró del almacén origen al quedar en 0.";
            }

            return response()->json([
                'status'  => 'success',
                'message' => $msg,
                'data'    => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Desvincula un producto de un almacén específico (solo si stock_physical y stock_reserved son 0).
     */
    public function detachWarehouse(Request $request, string $id, string $warehouseId, ProductWarehouseAssignmentService $service): JsonResponse
    {
        $user = $request->user();
        $product = Product::withoutGlobalScopes()->findOrFail($id);
        $warehouse = Warehouse::findOrFail($warehouseId);

        try {
            $service->detachFromWarehouse($product, $warehouse, $user);

            return response()->json([
                'status'  => 'success',
                'message' => "Producto retirado del almacén \"{$warehouse->name}\" sin afectar sus datos ni imágenes.",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}

