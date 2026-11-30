<?php

namespace App\Console\Commands;

use App\Models\Carrier;
use App\Models\CarrierCoverage;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\FinancialSetting;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Warehouse;
use App\Models\WarehouseInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class PurgeTestDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'system:purge-test-data {--force : Ejecutar limpieza sin confirmación interactiva}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Vacía todos los registros operativos de proveedores, couriers, administradores y dropshippers, conservando estrictamente los 4 usuarios de Bolidrop y reseteando billeteras a Bs. 0.00 con Cero Descuadre.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('========================================================================');
        $this->info('INICIANDO VACIADO DE REGISTROS Y PURGA DE USUARIOS - BOLIDROP BOLIVIA');
        $this->info('========================================================================');

        if (!$this->option('force') && !$this->confirm('¿Deseas vaciar TODOS los pedidos, rendiciones, kardex y movimientos, conservando SOLO los 4 usuarios de Bolidrop?', false)) {
            $this->warn('Operación cancelada por el usuario.');
            return self::SUCCESS;
        }

        try {
            // Compatibilidad agnóstica de motor (MySQL, MariaDB, SQLite, PostgreSQL)
            Schema::disableForeignKeyConstraints();

            // 1. Tablas operativas, transaccionales y de logs a vaciar
            $tablesToTruncate = [
                'order_items',
                'orders',
                'carrier_cash_settlements',
                'inventory_kardex',
                'inventory_movements',
                'stock_transfers',
                'inventory_alerts',
                'wallet_transactions',
                'wallet_topups',
                'wallet_withdrawals',
                'bank_settlement_batches',
                'shipping_manifests',
                'delivery_notes',
                'failed_deliveries',
                'daily_metrics_snapshots',
                'store_webhook_logs',
                'store_integrations',
                'notification_logs',
                'purchase_order_items',
                'purchase_orders',
                'customers',
                'leads',
                'personal_access_tokens',
                'sessions',
            ];

            foreach ($tablesToTruncate as $table) {
                if (Schema::hasTable($table)) {
                    $count = DB::table($table)->count();
                    DB::table($table)->delete();
                    $this->line(" • Tabla '{$table}': vaciada ({$count} registros eliminados).");
                }
            }

            // 2. Limpiar almacenes de prueba temporales
            if (Schema::hasTable('warehouses')) {
                $testWarehouses = Warehouse::whereIn('code', ['PRP-01', 'TEST-01'])->get();
                foreach ($testWarehouses as $tw) {
                    if (Schema::hasTable('warehouse_inventories')) {
                        WarehouseInventory::where('warehouse_id', $tw->id)->delete();
                    }
                    $this->line(" • Almacén de prueba '{$tw->name}' ({$tw->code}) eliminado.");
                    $tw->delete();
                }
            }

            // 3. Resetear inventario de almacenes restantes a stock limpio (100 físico, 0 reservado)
            if (Schema::hasTable('warehouse_inventories')) {
                WarehouseInventory::query()->update([
                    'stock_physical'  => 100,
                    'stock_reserved'  => 0,
                    'stock_available' => 100,
                ]);
                $this->line(' • Inventario en bodegas reseteado a 100 unidades disponibles y 0 reservadas.');
            }

            // 4. Asegurar Tenant Principal
            $tenant = Tenant::firstOrCreate(
                ['domain' => 'bolidrop.bo'],
                [
                    'code'          => 'bolidrop_bolivia',
                    'company_name'  => 'Bolidrop Bolivia S.R.L.',
                    'legal_nit'     => '1028493021',
                    'country_code'  => 'BO',
                    'currency_code' => 'BOB',
                    'support_email' => 'soporte@bolidrop.bo',
                    'support_phone' => '+591 70012345',
                    'is_active'     => true,
                ]
            );

            // 5. Mantener ESTRICTAMENTE los 4 usuarios oficiales de Bolidrop
            $allowedEmails = [
                'admin@bolidrop.bo',
                'proveedor@bolidrop.bo',
                'dropshipper@bolidrop.bo',
                'carrier@bolidrop.bo',
            ];

            // Eliminar cualquier usuario que no sea uno de los 4 de Bolidrop
            $deletedCount = 0;
            $usersToDelete = User::whereNotIn('email', $allowedEmails)->get();
            foreach ($usersToDelete as $delUser) {
                if (Schema::hasTable('wallets')) {
                    Wallet::where('user_id', $delUser->id)->delete();
                }
                $delUser->delete();
                $deletedCount++;
            }
            if ($deletedCount > 0) {
                $this->line(" • Usuarios ajenos/de prueba eliminados: {$deletedCount}.");
            }

            // Asegurar que los 4 usuarios existan con sus roles correspondientes
            $admin = User::updateOrCreate(
                ['email' => 'admin@bolidrop.bo'],
                [
                    'tenant_id'   => $tenant->id,
                    'name'        => 'Administrador Bolidrop Bolivia',
                    'password'    => Hash::make('password123'),
                    'role'        => 'tenant_admin',
                    'phone'       => '+591 70011111',
                    'document_id' => '5432101 SC',
                    'city'        => 'Santa Cruz de la Sierra',
                    'department'  => 'Santa Cruz',
                    'is_active'   => true,
                ]
            );

            $provider = User::updateOrCreate(
                ['email' => 'proveedor@bolidrop.bo'],
                [
                    'tenant_id'             => $tenant->id,
                    'name'                  => 'Importadora Oriental Mayorista',
                    'password'              => Hash::make('password123'),
                    'role'                  => 'provider',
                    'phone'                 => '+591 70022222',
                    'document_id'           => '1029384019',
                    'company_or_store_name' => 'Megabodega Bolivia S.A.',
                    'city'                  => 'Santa Cruz de la Sierra',
                    'department'            => 'Santa Cruz',
                    'is_active'             => true,
                ]
            );

            $dropshipper = User::updateOrCreate(
                ['email' => 'dropshipper@bolidrop.bo'],
                [
                    'tenant_id'             => $tenant->id,
                    'name'                  => 'Vendedor E-commerce Emprendedor',
                    'password'              => Hash::make('password123'),
                    'role'                  => 'dropshipper',
                    'phone'                 => '+591 70033333',
                    'document_id'           => '7891234 LP',
                    'company_or_store_name' => 'Tienda Digital Flash',
                    'city'                  => 'La Paz',
                    'department'            => 'La Paz',
                    'is_active'             => true,
                ]
            );

            $carrier = User::updateOrCreate(
                ['email' => 'carrier@bolidrop.bo'],
                [
                    'tenant_id'             => $tenant->id,
                    'name'                  => 'Repartidor DEX Express Carlos',
                    'password'              => Hash::make('password123'),
                    'role'                  => 'carrier',
                    'phone'                 => '+591 70044444',
                    'document_id'           => '6543210 SC',
                    'company_or_store_name' => 'DEX Courier SCZ Móvil #14',
                    'city'                  => 'Santa Cruz de la Sierra',
                    'department'            => 'Santa Cruz',
                    'is_active'             => true,
                ]
            );

            // 6. Resetear billeteras de los 4 usuarios a Bs. 0.00 (Zero Drift)
            foreach ([$admin, $provider, $dropshipper, $carrier] as $u) {
                $w = Wallet::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'user_id' => $u->id],
                    ['currency' => 'BOB', 'balance_available' => 0.00, 'balance_pending' => 0.00, 'balance_withdrawn' => 0.00]
                );
                $w->update([
                    'balance_available' => 0.00,
                    'balance_pending'   => 0.00,
                    'balance_withdrawn' => 0.00,
                ]);
            }
            $this->line(' • Las 4 billeteras han sido reseteadas a Bs. 0.00 con Cero Descuadre.');

            // 7. Asegurar Transportadora Base DEX y Coberturas si no existieran
            if (Schema::hasTable('carriers') && Carrier::count() === 0) {
                $dex = Carrier::create([
                    'tenant_id'        => $tenant->id,
                    'code'             => 'dex_bolivia',
                    'name'             => 'DEX Bolivia Express',
                    'contact_name'     => 'Operaciones DEX',
                    'contact_phone'    => '+591 71000001',
                    'has_cod_service'  => true,
                    'integration_mode' => 'manifest_file',
                    'is_active'        => true,
                ]);
                if (Schema::hasTable('carrier_coverages')) {
                    CarrierCoverage::create([
                        'tenant_id'          => $tenant->id,
                        'carrier_id'         => $dex->id,
                        'department'         => 'Santa Cruz',
                        'city'               => 'Santa Cruz de la Sierra',
                        'zone_type'          => 'urban',
                        'base_shipping_bob'  => 18.00,
                        'cod_fee_percentage' => 0.00,
                        'estimated_delivery_days' => 1,
                    ]);
                }
            }

            // 8. Asegurar Bodega Principal si no existiera
            if (Schema::hasTable('warehouses') && Warehouse::count() === 0) {
                Warehouse::create([
                    'tenant_id'     => $tenant->id,
                    'provider_id'   => $provider->id,
                    'code'          => 'AL-PR-01',
                    'name'          => 'Almacen Principal SCZ',
                    'department'    => 'Santa Cruz',
                    'city'          => 'Santa Cruz de la Sierra',
                    'address'       => 'Av. Parque Industrial MZ 01',
                    'contact_phone' => '61240842',
                    'is_active'     => true,
                ]);
            }

            Schema::enableForeignKeyConstraints();

            // 9. Limpiar cachés de la aplicación
            Artisan::call('optimize:clear');
            $this->line(' • Caché de configuración, rutas y vistas compiladas purgada.');

            $this->info('========================================================================');
            $this->info('VACIADO Y PURGA COMPLETADOS AL 100%:');
            $this->line(' • Usuarios en el sistema: EXACTAMENTE ' . User::count() . ' (Solo los 4 de Bolidrop)');
            $this->line(' • Pedidos en el sistema: 0');
            $this->line(' • Rendiciones en el sistema: 0');
            $this->line(' • Movimientos en Kardex: 0');
            $this->line(' • Transacciones de Billetera: 0');
            $this->line(' • Saldo de todas las Billeteras: 0.00 BOB');
            $this->info('========================================================================');

            return self::SUCCESS;

        } catch (\Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('Error durante la purga: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
