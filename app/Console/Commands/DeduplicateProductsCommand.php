<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\WarehouseInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class DeduplicateProductsCommand extends Command
{
    protected $signature = 'products:deduplicate
        {--dry-run : Simular la consolidación sin modificar la base de datos}
        {--force : Ejecutar la consolidación sin confirmación interactiva}
        {--delete-orphan-images : Eliminar archivos físicos de imágenes duplicadas que queden sin uso}';

    protected $description = 'Consolida productos duplicados (mismo nombre normalizado y proveedor) en un único producto maestro con 1 imagen y todos sus almacenes intactos.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $deleteOrphanImages = (bool) $this->option('delete-orphan-images');

        $this->info('========================================================================');
        $this->info('CONSOLIDACIÓN MULTI-ALMACÉN DE PRODUCTOS DUPLICADOS - BOLIDROP BOLIVIA');
        $this->info('========================================================================');

        $products = Product::withoutGlobalScopes()
            ->with('warehouseInventories')
            ->orderBy('created_at')
            ->get();

        // Agrupar por tenant_id + nombre normalizado (ignora tildes, mayúsculas y espacios extra)
        $groups = $products->groupBy(function (Product $p) {
            $nameKey = \App\Services\Inventory\ProductCatalogConsolidator::normalizeNameKey($p->name);
            return $nameKey !== '' ? "{$p->tenant_id}|{$nameKey}" : "id|{$p->id}";
        })->filter(fn ($group) => $group->count() > 1);

        if ($groups->isEmpty()) {
            $this->info('✅ No se detectaron productos duplicados. El catálogo ya está normalizado.');
            return self::SUCCESS;
        }

        $this->warn("Se detectaron {$groups->count()} grupo(s) de productos duplicados:");

        $summaryRows = [];
        $totalDuplicatesToRemove = 0;

        foreach ($groups as $group) {
            $master = $this->pickMasterProduct($group);
            $dupes = $group->reject(fn (Product $p) => $p->id === $master->id)->values();
            $totalDuplicatesToRemove += $dupes->count();

            $totalStock = $group->sum(fn (Product $p) => (int) $p->warehouseInventories->sum('stock_available'));
            $uniqueWarehouses = $group->flatMap(fn (Product $p) => $p->warehouseInventories->pluck('warehouse_id'))->unique()->count();

            $summaryRows[] = [
                $master->name,
                $master->sku,
                $dupes->count(),
                $uniqueWarehouses,
                $totalStock . ' uds',
            ];
        }

        $this->table(
            ['Producto Maestro', 'SKU Maestro', 'Duplicados a Fusionar', 'Almacenes Consolidados', 'Stock Total'],
            $summaryRows
        );

        if ($dryRun) {
            $this->comment('🔎 Modo --dry-run activo: no se realizó ningún cambio en la base de datos.');
            $this->comment('Para ejecutar la consolidación real usa: php artisan products:deduplicate --force');
            return self::SUCCESS;
        }

        if (!$this->option('force') && !$this->confirm("¿Confirmas consolidar {$totalDuplicatesToRemove} producto(s) duplicado(s) preservando stock, almacenes, pedidos y kardex?", false)) {
            $this->warn('Operación cancelada por el usuario.');
            return self::SUCCESS;
        }

        $candidateImagesToClean = [];
        $mergedCount = 0;

        DB::transaction(function () use ($groups, &$candidateImagesToClean, &$mergedCount) {
            foreach ($groups as $group) {
                $master = $this->pickMasterProduct($group);
                $dupes = $group->reject(fn (Product $p) => $p->id === $master->id)->values();

                // Si el maestro no tiene imágenes, heredar del primer duplicado que sí tenga
                $masterImages = is_array($master->images) ? array_values(array_filter($master->images)) : [];
                if (empty($masterImages)) {
                    foreach ($dupes as $d) {
                        $dImgs = is_array($d->images) ? array_values(array_filter($d->images)) : [];
                        if (!empty($dImgs)) {
                            $master->images = $dImgs;
                            $master->save();
                            $masterImages = $dImgs;
                            break;
                        }
                    }
                }

                foreach ($dupes as $dupe) {
                    // Recolectar posibles imágenes redundantes del duplicado
                    if (is_array($dupe->images)) {
                        foreach ($dupe->images as $img) {
                            if (is_string($img) && !in_array($img, $masterImages, true)) {
                                $candidateImagesToClean[] = $img;
                            }
                        }
                    }

                    // 1. Consolidar warehouse_inventories respetando unique(warehouse_id, product_id)
                    $dupeInventories = WarehouseInventory::withoutGlobalScopes()
                        ->where('product_id', $dupe->id)
                        ->get();

                    foreach ($dupeInventories as $dInv) {
                        $masterInv = WarehouseInventory::withoutGlobalScopes()
                            ->where('warehouse_id', $dInv->warehouse_id)
                            ->where('product_id', $master->id)
                            ->first();

                        if ($masterInv) {
                            $masterInv->stock_physical  += (int) $dInv->stock_physical;
                            $masterInv->stock_reserved  += (int) $dInv->stock_reserved;
                            $masterInv->stock_available += (int) $dInv->stock_available;
                            $masterInv->visible_public   = (bool) $masterInv->visible_public || (bool) $dInv->visible_public;
                            $masterInv->visible_sellers  = (bool) $masterInv->visible_sellers || (bool) $dInv->visible_sellers;
                            $masterInv->save();
                            $dInv->delete();
                        } else {
                            $dInv->product_id = $master->id;
                            $dInv->save();
                        }
                    }

                    // 2. Consolidar inventory_alerts respetando unique(warehouse_id, product_id)
                    if (Schema::hasTable('inventory_alerts')) {
                        $dupeAlerts = DB::table('inventory_alerts')->where('product_id', $dupe->id)->get();
                        foreach ($dupeAlerts as $alert) {
                            $existsInMaster = DB::table('inventory_alerts')
                                ->where('warehouse_id', $alert->warehouse_id)
                                ->where('product_id', $master->id)
                                ->exists();
                            if ($existsInMaster) {
                                DB::table('inventory_alerts')->where('id', $alert->id)->delete();
                            } else {
                                DB::table('inventory_alerts')->where('id', $alert->id)->update(['product_id' => $master->id]);
                            }
                        }
                    }

                    // 3. Reapuntar referencias históricas al producto maestro
                    $tablesWithProductId = [
                        'order_items',
                        'inventory_kardex',
                        'inventory_movements',
                        'stock_transfers',
                        'purchase_order_items',
                        'warehouse_seller_reserves',
                    ];

                    foreach ($tablesWithProductId as $table) {
                        if (Schema::hasTable($table)) {
                            DB::table($table)
                                ->where('product_id', $dupe->id)
                                ->update(['product_id' => $master->id]);
                        }
                    }

                    if (Schema::hasTable('daily_analytics_snapshots') && Schema::hasColumn('daily_analytics_snapshots', 'top_product_id')) {
                        DB::table('daily_analytics_snapshots')
                            ->where('top_product_id', $dupe->id)
                            ->update(['top_product_id' => $master->id]);
                    }

                    // 4. Eliminar el producto duplicado (todas las referencias ya apuntan al maestro)
                    $dupe->delete();
                    $mergedCount++;
                }
            }
        });

        // 5. Opcionalmente limpiar archivos físicos huérfanos en storage/app/public/products
        $deletedImagesCount = 0;
        if ($deleteOrphanImages && !empty($candidateImagesToClean)) {
            $stillUsedImages = Product::withoutGlobalScopes()
                ->pluck('images')
                ->flatten()
                ->filter()
                ->unique()
                ->all();

            foreach (array_unique($candidateImagesToClean) as $imgUrl) {
                if (in_array($imgUrl, $stillUsedImages, true)) {
                    continue;
                }
                if (str_starts_with($imgUrl, '/storage/')) {
                    $relative = ltrim(substr($imgUrl, strlen('/storage/')), '/');
                    if (Storage::disk('public')->exists($relative)) {
                        Storage::disk('public')->delete($relative);
                        $deletedImagesCount++;
                    }
                }
            }
        }

        $this->info("✅ Consolidación completada: {$mergedCount} producto(s) duplicado(s) unificados sin pérdida de stock ni historial.");
        if ($deleteOrphanImages) {
            $this->info("🧹 Imágenes redundantes eliminadas del disco: {$deletedImagesCount}");
        }

        return self::SUCCESS;
    }

    /**
     * Elige el producto maestro del grupo priorizando:
     * 1) El que tiene imágenes válidas
     * 2) El publicado
     * 3) El más antiguo (created_at)
     */
    protected function pickMasterProduct($group): Product
    {
        return $group->sortBy([
            fn (Product $p) => (!empty($p->images) && is_array($p->images)) ? 0 : 1,
            fn (Product $p) => $p->status === 'published' ? 0 : 1,
            fn (Product $p) => $p->created_at?->timestamp ?? 0,
        ])->first();
    }
}
