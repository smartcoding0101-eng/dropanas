<?php

namespace App\Console\Commands;

use App\Models\Carrier;
use App\Models\CarrierCoverage;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\FinancialSetting;
use App\Models\InventoryAlert;
use App\Models\InventoryKardex;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ShippingManifest;
use App\Models\StockTransfer;
use App\Models\StoreIntegration;
use App\Models\StoreWebhookLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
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
    protected $description = 'Vacía ABSOLUTAMENTE TODOS los productos, almacenes, inventarios, pedidos, rendiciones, kardex y movimientos, conservando ÚNICAMENTE los 4 usuarios de Bolidrop con billeteras en Bs. 0.00.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('========================================================================');
        $this->info('VACIADO TOTAL: PRODUCTOS, ALMACENES, PEDIDOS Y REGISTROS - BOLIDROP');
        $this->info('========================================================================');

        if (!$this->option('force') && !$this->confirm('¿Confirmas vaciar TODOS los productos, almacenes y registros, dejando SOLO los 4 usuarios de Bolidrop?', false)) {
            $this->warn('Operación cancelada por el usuario.');
            return self::SUCCESS;
        }

        try {
            // Compatibilidad total (MySQL, MariaDB, SQLite, PostgreSQL)
            Schema::disableForeignKeyConstraints();

            // 1. Lista exhaustiva de tablas a vaciar por completo
            $tablesToPurge = [
                'order_items',
                'orders',
                'carrier_cash_settlements',
                'inventory_kardex',
                'inventory_movements',
                'stock_transfers',
                'inventory_alerts',
                'warehouse_seller_reserves',
                'warehouse_inventories',
                'purchase_order_items',
                'purchase_orders',
                'products',
                'warehouses',
                'carrier_coverages',
                'carriers',
                'categories',
                'commission_rules',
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
                'customers',
                'leads',
                'personal_access_tokens',
                'sessions',
            ];

            foreach ($tablesToPurge as $table) {
                if (Schema::hasTable($table)) {
                    $count = DB::table($table)->count();
                    DB::table($table)->delete();
                    $this->line(" • Tabla '{$table}': vaciada ({$count} registros eliminados).");
                }
            }

            // 2. Asegurar Tenant Principal para los 4 usuarios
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

            // 3. Mantener ESTRICTAMENTE los 4 usuarios oficiales de Bolidrop
            $allowedEmails = [
                'admin@bolidrop.bo',
                'proveedor@bolidrop.bo',
                'dropshipper@bolidrop.bo',
                'carrier@bolidrop.bo',
            ];

            // Eliminar cualquier otro usuario ajeno
            $deletedUsers = 0;
            $usersToDelete = User::whereNotIn('email', $allowedEmails)->get();
            foreach ($usersToDelete as $delUser) {
                if (Schema::hasTable('wallets')) {
                    Wallet::where('user_id', $delUser->id)->delete();
                }
                $delUser->delete();
                $deletedUsers++;
            }
            if ($deletedUsers > 0) {
                $this->line(" • Usuarios ajenos eliminados: {$deletedUsers}.");
            }

            // Asegurar los 4 usuarios con credenciales oficiales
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

            // 4. Resetear las 4 billeteras a Bs. 0.00 exactos (Zero Drift)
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
            $this->line(' • Las 4 billeteras reseteadas a Bs. 0.00.');

            Schema::enableForeignKeyConstraints();

            // 5. Limpiar toda la caché
            Artisan::call('optimize:clear');
            $this->line(' • Caché purgada por completo.');

            $this->info('========================================================================');
            $this->info('VACIADO TOTAL FINALIZADO CON ÉXITO:');
            $this->line(' • Productos restantes: ' . (Schema::hasTable('products') ? Product::count() : 0));
            $this->line(' • Almacenes restantes: ' . (Schema::hasTable('warehouses') ? Warehouse::count() : 0));
            $this->line(' • Pedidos restantes: ' . (Schema::hasTable('orders') ? Order::count() : 0));
            $this->line(' • Usuarios en el sistema: EXACTAMENTE ' . User::count() . ' (Solo los 4 de Bolidrop)');
            $this->line(' • Saldo de billeteras: Bs. 0.00');
            $this->info('========================================================================');

            return self::SUCCESS;

        } catch (\Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('Error durante la purga: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
