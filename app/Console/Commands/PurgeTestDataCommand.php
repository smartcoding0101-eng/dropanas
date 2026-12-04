<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PurgeTestDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'system:purge-test-data
        {--force : Ejecutar limpieza sin confirmación interactiva}
        {--reset-passwords : Restablecer las contraseñas de los 4 usuarios a password123}
        {--keep-session= : ID de sesión web actual a preservar al purgar desde el panel admin}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Vacía el 100% de registros transaccionales, catálogos y archivos adjuntos, conservando ÚNICAMENTE los 4 usuarios oficiales de Bolidrop con sus contraseñas intactas y billeteras en Bs. 0.00.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('========================================================================');
        $this->info('VACIADO TOTAL 100% DEL SISTEMA - BOLIDROP (SOLO 4 USUARIOS CONSERVADOS)');
        $this->info('========================================================================');

        if (!$this->option('force') && !$this->confirm('¿Confirmas vaciar TODOS los registros, catálogos, billeteras y archivos, conservando ÚNICAMENTE los 4 usuarios oficiales de Bolidrop?', false)) {
            $this->warn('Operación cancelada por el usuario.');
            return self::SUCCESS;
        }

        try {
            // Compatibilidad total (MySQL, MariaDB, SQLite, PostgreSQL)
            Schema::disableForeignKeyConstraints();

            // 1. Lista exhaustiva de tablas a vaciar al 100% (Opción C)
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
                'financial_settings',
                'exchange_rates',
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
                'password_reset_tokens',
                'jobs',
                'job_batches',
                'failed_jobs',
            ];

            foreach ($tablesToPurge as $table) {
                if (Schema::hasTable($table)) {
                    $count = DB::table($table)->count();
                    DB::table($table)->delete();
                    $this->line(" • Tabla '{$table}': vaciada ({$count} registros eliminados).");
                }
            }

            // Limpiar sesiones (preservando la del admin si fue ejecutado desde la web)
            $keepSessionId = $this->option('keep-session');
            if (Schema::hasTable('sessions')) {
                $sessQuery = DB::table('sessions');
                if (!empty($keepSessionId)) {
                    $sessQuery->where('id', '!=', $keepSessionId);
                }
                $sessCount = $sessQuery->count();
                $sessQuery->delete();
                $this->line(" • Tabla 'sessions': limpiada ({$sessCount} sesiones cerradas).");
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

            // Eliminar cualquier otro usuario ajeno y sus billeteras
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

            // Preservar contraseñas y datos reales de los 4 usuarios si ya existen (solo crear si faltara alguno)
            $defaultProfiles = [
                'admin@bolidrop.bo' => [
                    'name'                  => 'Administrador Bolidrop Bolivia',
                    'role'                  => 'tenant_admin',
                    'phone'                 => '+591 70011111',
                    'document_id'           => '5432101 SC',
                    'company_or_store_name' => 'Bolidrop Bolivia S.R.L.',
                    'city'                  => 'Santa Cruz de la Sierra',
                    'department'            => 'Santa Cruz',
                ],
                'proveedor@bolidrop.bo' => [
                    'name'                  => 'Importadora Oriental Mayorista',
                    'role'                  => 'provider',
                    'phone'                 => '+591 70022222',
                    'document_id'           => '1029384019',
                    'company_or_store_name' => 'Megabodega Bolivia S.A.',
                    'city'                  => 'Santa Cruz de la Sierra',
                    'department'            => 'Santa Cruz',
                ],
                'dropshipper@bolidrop.bo' => [
                    'name'                  => 'Vendedor E-commerce Emprendedor',
                    'role'                  => 'dropshipper',
                    'phone'                 => '+591 70033333',
                    'document_id'           => '7891234 LP',
                    'company_or_store_name' => 'Tienda Digital Flash',
                    'city'                  => 'La Paz',
                    'department'            => 'La Paz',
                ],
                'carrier@bolidrop.bo' => [
                    'name'                  => 'Repartidor DEX Express Carlos',
                    'role'                  => 'carrier',
                    'phone'                 => '+591 70044444',
                    'document_id'           => '6543210 SC',
                    'company_or_store_name' => 'DEX Courier SCZ Móvil #14',
                    'city'                  => 'Santa Cruz de la Sierra',
                    'department'            => 'Santa Cruz',
                ],
            ];

            $preservedUsers = [];
            foreach ($defaultProfiles as $email => $attrs) {
                $user = User::firstOrCreate(
                    ['email' => $email],
                    array_merge($attrs, [
                        'tenant_id' => $tenant->id,
                        'password'  => Hash::make('password123'),
                        'is_active' => true,
                    ])
                );

                // Asegurar tenant_id y estado activo sin alterar contraseñas ni datos personalizados
                $needsSave = false;
                if ($user->tenant_id !== $tenant->id) {
                    $user->tenant_id = $tenant->id;
                    $needsSave = true;
                }
                if (!$user->is_active) {
                    $user->is_active = true;
                    $needsSave = true;
                }
                if ($this->option('reset-passwords')) {
                    $user->password = Hash::make('password123');
                    $needsSave = true;
                }
                if ($needsSave) {
                    $user->save();
                }

                $preservedUsers[] = $user;
            }

            // 4. Eliminar billeteras huérfanas y resetear las 4 billeteras oficiales a Bs. 0.00 exactos (Zero Drift)
            $preservedUserIds = collect($preservedUsers)->pluck('id')->all();
            if (Schema::hasTable('wallets')) {
                Wallet::whereNotIn('user_id', $preservedUserIds)->delete();
            }

            foreach ($preservedUsers as $u) {
                $w = Wallet::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'user_id' => $u->id, 'currency' => 'BOB'],
                    ['balance_available' => 0.00, 'balance_pending' => 0.00, 'balance_withdrawn' => 0.00]
                );
                $w->update([
                    'balance_available' => 0.00,
                    'balance_pending'   => 0.00,
                    'balance_withdrawn' => 0.00,
                ]);
            }
            $this->line(' • Las 4 billeteras reseteadas a Bs. 0.00 (Zero Drift).');

            Schema::enableForeignKeyConstraints();

            // 5. Limpiar archivos subidos huérfanos en storage/app/public/
            $publicDisk = Storage::disk('public');
            $storageFolders = ['products', 'topups', 'withdrawals', 'carrier_settlements', 'settlements', 'settings', 'imports', 'exports'];
            $deletedFiles = 0;
            foreach ($storageFolders as $folder) {
                if ($publicDisk->exists($folder)) {
                    $files = $publicDisk->allFiles($folder);
                    foreach ($files as $file) {
                        if (basename($file) === '.gitignore') {
                            continue;
                        }
                        if ($publicDisk->delete($file)) {
                            $deletedFiles++;
                        }
                    }
                    // Eliminar subdirectorios vacíos dejando limpia la raíz del disco público
                    foreach (array_reverse($publicDisk->allDirectories($folder)) as $subDir) {
                        if (empty($publicDisk->allFiles($subDir))) {
                            $publicDisk->deleteDirectory($subDir);
                        }
                    }
                    if (empty($publicDisk->allFiles($folder))) {
                        $publicDisk->deleteDirectory($folder);
                    }
                }
            }
            $this->line(" • Archivos multimedia y comprobantes eliminados del disco: {$deletedFiles}.");

            // 6. Limpiar toda la caché
            $this->call('optimize:clear');
            $this->line(' • Caché purgada por completo.');

            $this->info('========================================================================');
            $this->info('VACIADO TOTAL 100% FINALIZADO CON ÉXITO:');
            $this->line(' • Productos restantes: ' . (Schema::hasTable('products') ? Product::count() : 0));
            $this->line(' • Almacenes restantes: ' . (Schema::hasTable('warehouses') ? Warehouse::count() : 0));
            $this->line(' • Pedidos restantes: ' . (Schema::hasTable('orders') ? Order::count() : 0));
            $this->line(' • Usuarios en el sistema: EXACTAMENTE ' . User::count() . ' (Solo los 4 de Bolidrop, contraseñas intactas)');
            $this->line(' • Saldo de billeteras: Bs. 0.00');
            $this->info('========================================================================');

            return self::SUCCESS;

        } catch (\Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->error('Error durante la purga: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            return self::FAILURE;
        }
    }
}
