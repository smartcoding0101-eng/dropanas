<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Models\Warehouse;
use Database\Seeders\BoliviaEcosystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemPurgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_clears_all_records_files_and_extra_users_while_preserving_4_users_and_custom_passwords(): void
    {
        $this->seed(BoliviaEcosystemSeeder::class);
        Storage::fake('public');

        // Simular archivos subidos en disco público
        Storage::disk('public')->put('products/prod1.jpg', 'img');
        Storage::disk('public')->put('topups/t1/voucher.png', 'img');
        Storage::disk('public')->put('withdrawals/w1/qr.png', 'img');
        Storage::disk('public')->put('carrier_settlements/c1/dep.pdf', 'pdf');
        Storage::disk('public')->put('settlements/s1/batch.pdf', 'pdf');
        Storage::disk('public')->put('settings/s1/qr.png', 'img');

        // Personalizar contraseñas de los 4 usuarios oficiales
        $customPasswords = [
            'admin@bolidrop.bo'       => 'AdminReal#2026',
            'proveedor@bolidrop.bo'   => 'ProvReal#2026',
            'dropshipper@bolidrop.bo' => 'DropReal#2026',
            'carrier@bolidrop.bo'     => 'CarrReal#2026',
        ];
        foreach ($customPasswords as $email => $plain) {
            User::where('email', $email)->update(['password' => Hash::make($plain)]);
        }

        // Ejecutar purga extrema (Opción C)
        $exitCode = Artisan::call('system:purge-test-data', ['--force' => true]);
        $out = Artisan::output();
        $this->assertSame(0, $exitCode, "EXIT={$exitCode} OUTPUT:\n{$out}");

        // 1. Exactamente los 4 usuarios oficiales y contraseñas preservadas
        $this->assertSame(4, User::count());
        foreach ($customPasswords as $email => $plain) {
            $u = User::where('email', $email)->first();
            $this->assertNotNull($u, "Falta usuario oficial {$email}");
            $this->assertTrue(Hash::check($plain, $u->password), "La contraseña real de {$email} fue sobrescrita.");
        }

        // 2. Todas las tablas operativas y catálogos al 0%
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Warehouse::count());
        $this->assertSame(0, Category::count());
        $this->assertSame(0, Carrier::count());
        $this->assertSame(0, Order::count());
        $this->assertSame(0, WalletTransaction::count());
        $this->assertSame(0, WalletTopup::count());
        $this->assertSame(0, DB::table('financial_settings')->count());
        $this->assertSame(0, DB::table('exchange_rates')->count());
        $this->assertSame(0, DB::table('commission_rules')->count());

        // 3. Exactamente 4 billeteras en Bs. 0.00 y Zero Drift
        $this->assertSame(4, Wallet::count());
        foreach (Wallet::all() as $w) {
            $this->assertEquals(0.00, (float) $w->balance_available);
            $this->assertEquals(0.00, (float) $w->balance_pending);
            $this->assertEquals(0.00, (float) $w->balance_withdrawn);
        }
        $this->assertSame(0, Artisan::call('audit:reconcile-ledgers'));

        // 4. Archivos eliminados del disco público
        $this->assertEmpty(Storage::disk('public')->allFiles('products'));
        $this->assertEmpty(Storage::disk('public')->allFiles('topups'));
        $this->assertEmpty(Storage::disk('public')->allFiles('withdrawals'));
        $this->assertEmpty(Storage::disk('public')->allFiles('carrier_settlements'));
        $this->assertEmpty(Storage::disk('public')->allFiles('settlements'));
        $this->assertEmpty(Storage::disk('public')->allFiles('settings'));
    }

    public function test_web_purge_button_keeps_admin_logged_in_and_all_panels_render_cleanly_when_empty(): void
    {
        $this->seed(BoliviaEcosystemSeeder::class);
        Storage::fake('public');

        $admin       = User::where('email', 'admin@bolidrop.bo')->firstOrFail();
        $provider    = User::where('email', 'proveedor@bolidrop.bo')->firstOrFail();
        $dropshipper = User::where('email', 'dropshipper@bolidrop.bo')->firstOrFail();
        $carrier     = User::where('email', 'carrier@bolidrop.bo')->firstOrFail();

        // Bloquear purga a no-admin
        $this->actingAs($dropshipper)->post('/panel/admin/purge-records')->assertStatus(403);

        // Admin ejecuta botón web de purga
        $res = $this->actingAs($admin)->post('/panel/admin/purge-records');
        $res->assertRedirect(route('panel.admin'));
        $res->assertSessionHas('status');

        // Verificar que ninguna pantalla/panel colapsa (500) con la BD vacía al 100%
        $this->get('/')->assertOk();
        $this->actingAs($admin)->get('/panel/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/recargas')->assertOk();
        $this->actingAs($admin)->get('/admin/carriers')->assertOk();
        $this->actingAs($admin)->get('/panel/admin/kardex')->assertOk();
        $this->actingAs($admin)->get('/settlements')->assertOk();
        $this->actingAs($provider)->get('/panel/proveedor')->assertOk();
        $this->actingAs($provider)->get('/warehouses')->assertOk();
        $this->actingAs($provider)->get('/reportes')->assertOk();
        $this->actingAs($dropshipper)->get('/panel/dropshipper')->assertOk();
        $this->actingAs($dropshipper)->get('/catalogo')->assertOk();
        $this->actingAs($dropshipper)->get('/checkout-demo')->assertOk();
        $this->actingAs($dropshipper)->get('/reporte')->assertOk();
        $this->actingAs($carrier)->get('/panel/carrier')->assertOk();
        $this->actingAs($carrier)->get('/panel/carrier/reportes')->assertOk();
        $this->actingAs($admin)->get('/returns')->assertOk();
    }
}
