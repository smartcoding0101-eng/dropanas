<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\WarehouseInventory;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProductCatalogConsolidator
{
    /**
     * Genera la clave normalizada del nombre de producto (sin tildes, minúsculas, espacios colapsados).
     */
    public static function normalizeNameKey(?string $name): string
    {
        $clean = preg_replace('/\s+/', ' ', trim((string) $name));
        return Str::slug($clean);
    }

    /**
     * Consolida una colección de productos para garantizar que nunca aparezcan
     * tarjetas repetidas por el mismo producto aunque existan filas duplicadas en BD.
     * Reúne todos los almacenes activos bajo un único producto maestro sin duplicar almacenes.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public static function consolidate(Collection $products): Collection
    {
        if ($products->count() <= 1) {
            return $products->values();
        }

        $grouped = $products->groupBy(function (Product $p) {
            $nameKey = self::normalizeNameKey($p->name);
            return $nameKey !== '' ? "{$p->tenant_id}|{$nameKey}" : "id|{$p->id}";
        });

        $consolidated = new Collection();

        foreach ($grouped as $group) {
            if ($group->count() === 1) {
                $consolidated->push($group->first());
                continue;
            }

            // Elegir el producto maestro: priorizar el que tenga imagen, luego mayor stock, luego más antiguo
            $master = $group->sortBy([
                fn (Product $p) => (!empty($p->images) && is_array($p->images)) ? 0 : 1,
                fn (Product $p) => -1 * (int) $p->warehouseInventories->sum('stock_available'),
                fn (Product $p) => $p->created_at?->timestamp ?? 0,
            ])->first();

            // Heredar imagen si el maestro no tenía
            if (empty($master->images) || !is_array($master->images)) {
                foreach ($group as $item) {
                    if (!empty($item->images) && is_array($item->images)) {
                        $master->setAttribute('images', $item->images);
                        break;
                    }
                }
            }

            // Fusionar inventarios por warehouse_id (evitando duplicar un mismo almacén)
            $mergedByWarehouse = [];
            foreach ($group as $item) {
                foreach ($item->warehouseInventories as $inv) {
                    if (!$inv->warehouse || !$inv->warehouse->is_active) {
                        continue;
                    }
                    $whId = (string) $inv->warehouse_id;
                    if (!isset($mergedByWarehouse[$whId])) {
                        $clone = clone $inv;
                        $clone->setRelation('warehouse', $inv->warehouse);
                        $clone->setAttribute('source_product_id', (string) $item->id);
                        $mergedByWarehouse[$whId] = $clone;
                    } else {
                        $existing = $mergedByWarehouse[$whId];
                        $existing->stock_physical  = (int) $existing->stock_physical + (int) $inv->stock_physical;
                        $existing->stock_reserved  = (int) $existing->stock_reserved + (int) $inv->stock_reserved;
                        $existing->stock_available = (int) $existing->stock_available + (int) $inv->stock_available;
                        // Si el nuevo inventario tiene más stock que el anterior, usar su product_id como origen para checkout
                        if ((int) $inv->stock_available > 0 && (int) $existing->stock_available === (int) $inv->stock_available) {
                            $existing->setAttribute('source_product_id', (string) $item->id);
                        }
                    }
                }
            }

            $mergedInventories = collect(array_values($mergedByWarehouse))
                ->sortByDesc('stock_available')
                ->values();

            $master->setRelation('warehouseInventories', $mergedInventories);
            $consolidated->push($master);
        }

        return $consolidated->values();
    }
}
