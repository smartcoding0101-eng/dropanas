<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseInventory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ProductWarehouseAssignmentService
{
    public function __construct(
        protected KardexService $kardexService
    ) {}

    /**
     * Verifica si el usuario puede gestionar la asignación de almacenes para este producto.
     */
    public function canManageProduct(User $user, Product $product): bool
    {
        if ($user->isTenantAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        return $user->isProvider() && (string) $product->provider_id === (string) $user->id;
    }

    /**
     * Verifica si el usuario puede asignar o reasignar productos en este almacén.
     * Regla oficial:
     * - Admin: cualquier almacén del tenant.
     * - Proveedor: sus propios almacenes + almacenes centrales del Admin (provider_id IS NULL).
     */
    public function canUseWarehouse(User $user, Warehouse $warehouse): bool
    {
        if ($user->isTenantAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        if ($user->isProvider()) {
            return empty($warehouse->provider_id) || (string) $warehouse->provider_id === (string) $user->id;
        }

        return false;
    }

    /**
     * Retorna los almacenes activos elegibles para asignación según el perfil del usuario.
     */
    public function getEligibleWarehouses(User $user): Collection
    {
        return Warehouse::assignableBy($user)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN provider_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('department')
            ->orderBy('name')
            ->get();
    }

    /**
     * Asigna o actualiza 1 producto único en uno o varios almacenes simultáneamente
     * sin duplicar el registro del producto ni sus imágenes.
     *
     * @param  array<int, array<string, mixed>>  $assignments
     * @return array<int, WarehouseInventory>
     */
    public function assignToWarehouses(Product $product, array $assignments, User $actor): array
    {
        if (!$this->canManageProduct($actor, $product)) {
            throw new RuntimeException('No tienes permisos para asignar almacenes a este producto.');
        }

        if (empty($assignments)) {
            throw new InvalidArgumentException('Debes indicar al menos un almacén para asignar.');
        }

        $tenantId = $product->tenant_id ?? $actor->tenant_id;

        return DB::transaction(function () use ($product, $assignments, $actor, $tenantId) {
            $results = [];

            foreach ($assignments as $entry) {
                $warehouseId = $entry['warehouse_id'] ?? null;
                if (!$warehouseId) {
                    continue;
                }

                $warehouse = Warehouse::findOrFail($warehouseId);
                if (!$this->canUseWarehouse($actor, $warehouse)) {
                    throw new RuntimeException("No tienes permisos para asignar inventario en el almacén \"{$warehouse->name}\".");
                }

                $hasStockInput = array_key_exists('stock_physical', $entry) || array_key_exists('stock', $entry);
                $targetPhysical = $hasStockInput
                    ? max(0, (int) ($entry['stock_physical'] ?? $entry['stock'] ?? 0))
                    : null;

                $visiblePublic = array_key_exists('visible_public', $entry)
                    ? (bool) $entry['visible_public']
                    : null;
                $visibleSellers = array_key_exists('visible_sellers', $entry)
                    ? (bool) $entry['visible_sellers']
                    : null;
                $notes = isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                    ? trim((string) $entry['notes'])
                    : null;

                $inventory = WarehouseInventory::where('warehouse_id', $warehouse->id)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                if (!$inventory) {
                    $initialStock = $targetPhysical ?? 0;

                    $inventory = WarehouseInventory::create([
                        'tenant_id'       => $tenantId,
                        'warehouse_id'    => $warehouse->id,
                        'product_id'      => $product->id,
                        'stock_physical'  => $initialStock,
                        'stock_reserved'  => 0,
                        'stock_available' => $initialStock,
                        'visible_public'  => $visiblePublic ?? true,
                        'visible_sellers' => $visibleSellers ?? true,
                    ]);

                    if ($initialStock > 0) {
                        $this->kardexService->recordOpeningBalance(
                            $inventory,
                            $actor->id,
                            $notes ?? "Asignación de producto existente (SKU: {$product->sku}) en almacén {$warehouse->name}"
                        );
                    }
                } else {
                    $dirtyVisibility = false;
                    if ($visiblePublic !== null && (bool) $inventory->visible_public !== $visiblePublic) {
                        $inventory->visible_public = $visiblePublic;
                        $dirtyVisibility = true;
                    }
                    if ($visibleSellers !== null && (bool) $inventory->visible_sellers !== $visibleSellers) {
                        $inventory->visible_sellers = $visibleSellers;
                        $dirtyVisibility = true;
                    }
                    if ($dirtyVisibility) {
                        $inventory->save();
                    }

                    if ($targetPhysical !== null) {
                        if ($targetPhysical < (int) $inventory->stock_reserved) {
                            throw new RuntimeException(
                                "El stock físico en \"{$warehouse->name}\" ({$targetPhysical}) no puede ser menor al stock reservado por pedidos activos ({$inventory->stock_reserved})."
                            );
                        }

                        $delta = $targetPhysical - (int) $inventory->stock_physical;
                        if ($delta !== 0) {
                            $this->kardexService->recordManualAdjustment(
                                (string) $tenantId,
                                (string) $warehouse->id,
                                (string) $product->id,
                                $delta,
                                $notes ?? "Actualización de inventario multi-almacén para SKU {$product->sku} en {$warehouse->name}",
                                $actor->id
                            );
                            $inventory->refresh();
                        }
                    }
                }

                $results[] = $inventory->load('warehouse');
            }

            return $results;
        });
    }

    /**
     * Reasigna un producto (y opcionalmente traslada todo o parte de su stock disponible)
     * desde un almacén origen hacia un almacén destino con trazabilidad completa en Kardex y StockTransfer.
     */
    public function reassignWarehouse(
        Product $product,
        Warehouse $fromWarehouse,
        Warehouse $toWarehouse,
        ?int $quantity,
        bool $detachOriginIfEmpty,
        User $actor,
        ?string $notes = null
    ): array {
        if (!$this->canManageProduct($actor, $product)) {
            throw new RuntimeException('No tienes permisos para reasignar almacenes de este producto.');
        }

        if ((string) $fromWarehouse->id === (string) $toWarehouse->id) {
            throw new InvalidArgumentException('El almacén de origen y destino deben ser diferentes.');
        }

        if (!$this->canUseWarehouse($actor, $fromWarehouse) || !$this->canUseWarehouse($actor, $toWarehouse)) {
            throw new RuntimeException('No tienes permisos sobre alguno de los almacenes seleccionados.');
        }

        $tenantId = $product->tenant_id ?? $actor->tenant_id;

        return DB::transaction(function () use ($product, $fromWarehouse, $toWarehouse, $quantity, $detachOriginIfEmpty, $actor, $notes, $tenantId) {
            $sourceInventory = WarehouseInventory::where('warehouse_id', $fromWarehouse->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (!$sourceInventory) {
                throw new RuntimeException("El producto no está asignado al almacén de origen \"{$fromWarehouse->name}\".");
            }

            $available = (int) $sourceInventory->stock_available;
            $qtyToMove = $quantity === null ? $available : $quantity;

            if ($qtyToMove < 0) {
                throw new InvalidArgumentException('La cantidad a reasignar no puede ser negativa.');
            }

            if ($qtyToMove > $available) {
                throw new RuntimeException(
                    "Stock insuficiente en \"{$fromWarehouse->name}\". Disponible para reasignar: {$available} uds, solicitado: {$qtyToMove} uds."
                );
            }

            $targetInventory = WarehouseInventory::where('warehouse_id', $toWarehouse->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (!$targetInventory) {
                $targetInventory = WarehouseInventory::create([
                    'tenant_id'       => $tenantId,
                    'warehouse_id'    => $toWarehouse->id,
                    'product_id'      => $product->id,
                    'stock_physical'  => 0,
                    'stock_reserved'  => 0,
                    'stock_available' => 0,
                    'visible_public'  => (bool) $sourceInventory->visible_public,
                    'visible_sellers' => (bool) $sourceInventory->visible_sellers,
                ]);
            }

            $transfer = null;
            if ($qtyToMove > 0) {
                $sourceInventory->stock_physical -= $qtyToMove;
                $sourceInventory->stock_available -= $qtyToMove;
                $sourceInventory->save();

                $targetInventory->stock_physical += $qtyToMove;
                $targetInventory->stock_available += $qtyToMove;
                $targetInventory->save();

                $transfer = StockTransfer::create([
                    'tenant_id'         => $tenantId,
                    'product_id'        => $product->id,
                    'from_warehouse_id' => $fromWarehouse->id,
                    'to_warehouse_id'   => $toWarehouse->id,
                    'requested_by'      => $actor->id,
                    'approved_by'       => $actor->id,
                    'quantity'          => $qtyToMove,
                    'status'            => 'completed',
                    'notes'             => $notes ?? "Reasignación de almacén ({$fromWarehouse->code} → {$toWarehouse->code})",
                    'completed_at'      => now(),
                ]);

                $this->kardexService->recordStockTransfer(
                    $sourceInventory->load('warehouse'),
                    $targetInventory->load('warehouse'),
                    $product,
                    $qtyToMove,
                    (string) $transfer->id,
                    $actor->id,
                    $notes ?? 'Reasignación de almacén sin duplicación de producto'
                );
            }

            $originDetached = false;
            if ($detachOriginIfEmpty && (int) $sourceInventory->stock_physical === 0 && (int) $sourceInventory->stock_reserved === 0) {
                $sourceInventory->delete();
                $originDetached = true;
            }

            return [
                'moved_quantity'  => $qtyToMove,
                'origin_detached' => $originDetached,
                'transfer'        => $transfer,
                'target_inventory'=> $targetInventory->fresh('warehouse'),
                'source_inventory'=> $originDetached ? null : $sourceInventory->fresh('warehouse'),
            ];
        });
    }

    /**
     * Retira la asignación de un producto en un almacén (solo si no tiene stock físico ni reservado).
     */
    public function detachFromWarehouse(Product $product, Warehouse $warehouse, User $actor): void
    {
        if (!$this->canManageProduct($actor, $product)) {
            throw new RuntimeException('No tienes permisos para desvincular almacenes de este producto.');
        }

        if (!$this->canUseWarehouse($actor, $warehouse)) {
            throw new RuntimeException("No tienes permisos sobre el almacén \"{$warehouse->name}\".");
        }

        DB::transaction(function () use ($product, $warehouse) {
            $inventory = WarehouseInventory::where('warehouse_id', $warehouse->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                return;
            }

            if ((int) $inventory->stock_reserved > 0) {
                throw new RuntimeException(
                    "No se puede desvincular de \"{$warehouse->name}\" porque existen {$inventory->stock_reserved} unidades reservadas en pedidos activos."
                );
            }

            if ((int) $inventory->stock_physical > 0) {
                throw new RuntimeException(
                    "No se puede desvincular de \"{$warehouse->name}\" porque aún tiene {$inventory->stock_physical} unidades físicas. Reasigna el stock a otro almacén o ajústalo a 0 primero."
                );
            }

            $inventory->delete();
        });
    }
}
