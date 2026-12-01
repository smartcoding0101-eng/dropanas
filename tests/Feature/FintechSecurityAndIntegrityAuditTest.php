<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Warehouse;
use App\Models\WarehouseInventory;
use App\Services\Finance\CarrierSettlementService;
use App\Services\Payments\Adapters\BinancePayAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class FintechSecurityAndIntegrityAuditTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $provider;
    protected User $dropshipperA;
    protected User $dropshipperB;
    protected User $carrier;
    protected Warehouse $wh1;
    protected Warehouse $wh2;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();

        $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant_admin']);
        $this->provider = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'provider']);
        $this->dropshipperA = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'dropshipper']);
        $this->dropshipperB = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'dropshipper']);
        $this->carrier = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'carrier']);

        $cat = Category::create(['tenant_id' => $this->tenant->id, 'name' => 'Tech', 'slug' => 'tech']);

        $this->wh1 = Warehouse::create([
            'tenant_id' => $this->tenant->id, 'provider_id' => $this->provider->id,
            'name' => 'Bodega SCZ', 'code' => 'AUD-SCZ', 'department' => 'Santa Cruz', 'city' => 'Santa Cruz',
            'address' => 'Av 1', 'is_active' => true,
        ]);
        $this->wh2 = Warehouse::create([
            'tenant_id' => $this->tenant->id, 'provider_id' => $this->provider->id,
            'name' => 'Bodega LPZ', 'code' => 'AUD-LPZ', 'department' => 'La Paz', 'city' => 'La Paz',
            'address' => 'Av 2', 'is_active' => true,
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id, 'provider_id' => $this->provider->id, 'category_id' => $cat->id,
            'name' => 'Producto Auditado', 'slug' => 'producto-auditado', 'sku' => 'AUD-001',
            'cost_price_bob' => 50, 'min_price_bob' => 70, 'suggested_price_bob' => 120,
            'status' => 'published', 'is_cod_available' => true,
        ]);

        WarehouseInventory::create([
            'tenant_id' => $this->tenant->id, 'warehouse_id' => $this->wh1->id, 'product_id' => $this->product->id,
            'stock_physical' => 25, 'stock_reserved' => 0, 'stock_available' => 25,
        ]);
    }

    /** H-01: Visitar /checkout-demo JAMÁS debe inyectar saldo gratis en la billetera del usuario */
    public function test_checkout_demo_never_injects_free_wallet_balance(): void
    {
        $wallet = Wallet::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->dropshipperA->id, 'currency' => 'BOB',
            'balance_available' => 0.00, 'balance_pending' => 0.00, 'balance_withdrawn' => 0.00,
        ]);

        $this->actingAs($this->dropshipperA)->get('/checkout-demo')->assertStatus(200);

        $wallet->refresh();
        $this->assertEquals(0.00, (float) $wallet->balance_available);
    }

    /** H-02 & H-03: Roles no administrativos son bloqueados con 403 en /panel/admin, /settlements y /reports */
    public function test_non_admin_cannot_access_admin_panel_settlements_or_reports(): void
    {
        foreach ([$this->dropshipperA, $this->provider, $this->carrier] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get('/panel/admin')->assertStatus(403);
            $this->actingAs($nonAdmin)->get('/settlements')->assertStatus(403);
            $this->actingAs($nonAdmin)->post('/settlements', ['bank_name' => 'BNB'])->assertStatus(403);
            $this->actingAs($nonAdmin)->get('/reports')->assertStatus(403);
            $this->actingAs($nonAdmin)->get('/reports/api/kpis')->assertStatus(403);
        }

        // El admin SÍ tiene acceso legítimo
        $this->actingAs($this->admin)->get('/panel/admin')->assertStatus(200);
        $this->actingAs($this->admin)->get('/settlements')->assertStatus(200);
        $this->actingAs($this->admin)->get('/reports')->assertStatus(200);
    }

    /** H-04: Binance Pay Webhook rechaza peticiones sin firma HMAC cuando existe secret_key */
    public function test_binance_pay_webhook_rejects_missing_or_invalid_hmac_signature(): void
    {
        Config::set('services.binance.secret_key', 'super-secret-fintech-key');
        $adapter = app(BinancePayAdapter::class);

        $payload = ['bizStatus' => 'PAY_SUCCESS', 'data' => ['merchantTradeNo' => 'ORD-1']];

        // Sin headers HMAC -> DEBE ser rechazado (antes hacía bypass devolviendo true!)
        $this->assertFalse($adapter->verifyWebhook($payload, []));

        // Con firma inválida -> rechazado
        $this->assertFalse($adapter->verifyWebhook($payload, [
            'binancepay-timestamp' => ['1700000000000'],
            'binancepay-nonce'     => ['abc123'],
            'binancepay-signature' => ['INVALID_SIGNATURE'],
        ]));

        // Con firma HMAC-SHA512 válida -> aceptado
        $ts = '1700000000000';
        $nonce = 'nonce999';
        $validSig = strtoupper(hash_hmac('sha512', "{$ts}\n{$nonce}\n" . json_encode($payload) . "\n", 'super-secret-fintech-key'));
        $this->assertTrue($adapter->verifyWebhook($payload, [
            'binancepay-timestamp' => [$ts],
            'binancepay-nonce'     => [$nonce],
            'binancepay-signature' => [$validSig],
        ]));
    }

    /** H-05 & H-10: RBAC en inventario, rendiciones courier, devoluciones y anti-IDOR en etiquetas */
    public function test_rbac_and_idor_protections_across_logistics_and_fintech(): void
    {
        // Dropshipper NO puede transferir stock ni enviar rendición de courier
        $this->actingAs($this->dropshipperA)->postJson('/inventory/transfer', [
            'from_warehouse_id' => $this->wh1->id,
            'to_warehouse_id'   => $this->wh2->id,
            'product_id'        => $this->product->id,
            'quantity'          => 5,
        ])->assertStatus(403);

        $this->actingAs($this->dropshipperA)->post('/carrier/settlements', [])->assertStatus(403);

        // Anti-IDOR en etiquetas térmicas y notas de entrega
        $carrierModel = Carrier::create([
            'tenant_id' => $this->tenant->id, 'name' => 'DEX', 'code' => 'dex_audit',
            'has_cod_service' => true, 'is_active' => true,
        ]);

        $orderA = Order::create([
            'tenant_id' => $this->tenant->id, 'dropshipper_id' => $this->dropshipperA->id,
            'warehouse_id' => $this->wh1->id, 'carrier_id' => $carrierModel->id,
            'order_number' => 'ORD-AUD-IDOR', 'customer_name' => 'Cliente A', 'customer_phone' => '70000001',
            'shipping_department' => 'Santa Cruz', 'shipping_city' => 'Santa Cruz', 'shipping_address' => 'Calle 1',
            'total_amount_bob' => 120, 'cost_amount_bob' => 50, 'shipping_fee_bob' => 20,
            'platform_fee_bob' => 10, 'dropshipper_profit_bob' => 45, 'status' => 'dispatched',
        ]);

        // Dropshipper B NO puede ver la etiqueta ni procesar devolución de la orden de A
        $this->actingAs($this->dropshipperB)->get("/orders/{$orderA->id}/label")->assertStatus(403);
        $this->actingAs($this->dropshipperB)->get("/orders/{$orderA->id}/delivery-note")->assertStatus(403);
        $this->actingAs($this->dropshipperB)->post("/returns/{$orderA->id}/process")->assertStatus(403);

        // Dropshipper A SÍ puede ver la etiqueta de su propia orden
        $this->actingAs($this->dropshipperA)->get("/orders/{$orderA->id}/label")->assertStatus(200);
    }

    /** H-07: Integridad matemática en rendición de courier (rechaza montos manipulados y cobra 1 solo fee por orden multi-item) */
    public function test_carrier_settlement_validates_amounts_and_charges_provider_fee_once_per_order(): void
    {
        $carrierModel = Carrier::create([
            'tenant_id' => $this->tenant->id, 'name' => 'DEX', 'code' => 'dex_fin',
            'has_cod_service' => true, 'is_active' => true,
        ]);

        $order = Order::create([
            'tenant_id' => $this->tenant->id, 'dropshipper_id' => $this->dropshipperA->id,
            'warehouse_id' => $this->wh1->id, 'carrier_id' => $carrierModel->id,
            'order_number' => 'ORD-AUD-FIN', 'customer_name' => 'Cliente Fin', 'customer_phone' => '70000002',
            'shipping_department' => 'Santa Cruz', 'shipping_city' => 'Santa Cruz', 'shipping_address' => 'Calle 2',
            'total_amount_bob' => 240.00, 'cost_amount_bob' => 100.00, 'shipping_fee_bob' => 20.00,
            'platform_fee_seller_bob' => 5.00, 'platform_fee_provider_bob' => 5.00, 'platform_fee_bob' => 10.00,
            'dropshipper_profit_bob' => 115.00, 'status' => 'delivered',
        ]);

        // 2 ítems del mismo proveedor (50 Bs cada uno = 100 Bs costo total)
        OrderItem::create([
            'tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'product_id' => $this->product->id, 'provider_id' => $this->provider->id,
            'quantity' => 1, 'unit_cost_bob' => 50.00, 'unit_price_bob' => 120.00, 'subtotal_bob' => 120.00,
        ]);
        OrderItem::create([
            'tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'product_id' => $this->product->id, 'provider_id' => $this->provider->id,
            'quantity' => 1, 'unit_cost_bob' => 50.00, 'unit_price_bob' => 120.00, 'subtotal_bob' => 120.00,
        ]);

        $service = app(CarrierSettlementService::class);

        // Monto manipulado (flete inflado a 50 en vez de 20) debe ser rechazado
        $this->expectException(\RuntimeException::class);
        try {
            $service->submitRouteSettlement($this->carrier, [$order->id], 240.00, 50.00, 190.00);
        } catch (\RuntimeException $e) {
            // Verificar luego que con los montos reales sí funciona y descuenta 5 Bs UNA sola vez al proveedor (100 - 5 = 95 Bs)
            $settlement = $service->submitRouteSettlement($this->carrier, [$order->id], 240.00, 20.00, 220.00);
            $service->approveSettlement($settlement, $this->admin);

            $providerWallet = Wallet::where('user_id', $this->provider->id)->first();
            $this->assertEquals(95.00, (float) $providerWallet->balance_available);
            throw $e;
        }
    }

    /** H-08 + OWASP Security Headers: Crear usuario vía Admin API crea Wallet con columnas válidas y responde headers OWASP */
    public function test_admin_user_creation_creates_valid_wallet_and_responses_have_security_headers(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/users', [
            'name' => 'Nuevo Proveedor Auditado',
            'email' => 'nuevo.prov.audit@bolidrop.bo',
            'password' => 'ClaveSegura2026!',
            'role' => 'provider',
            'phone' => '+591 71234567',
            'document_id' => '4567890 SC',
            'city' => 'Santa Cruz',
            'department' => 'Santa Cruz',
        ]);

        $res->assertStatus(201);
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $newUser = User::where('email', 'nuevo.prov.audit@bolidrop.bo')->firstOrFail();
        $this->assertDatabaseHas('wallets', [
            'user_id'           => $newUser->id,
            'balance_available' => 0.00,
        ]);
    }

    /** Reconciliación --sync-to-ledger elimina los Bs. 10,000 fantasma heredados y logra Zero Drift */
    public function test_reconcile_ledgers_sync_to_ledger_removes_phantom_balances_cleanly(): void
    {
        // Escenario real de cPanel:
        // 1. Provider con 10,320 en saldo y 320 en ledger -> debe quedar en 320.00
        $wProv = Wallet::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->provider->id, 'currency' => 'BOB',
            'balance_available' => 10320.00, 'balance_pending' => 0.00, 'balance_withdrawn' => 0.00,
        ]);
        \App\Models\WalletTransaction::create([
            'tenant_id' => $this->tenant->id, 'wallet_id' => $wProv->id,
            'transaction_type' => 'order_cost_payout', 'amount' => 320.00, 'balance_after' => 320.00,
            'description' => 'Venta real auditada',
        ]);

        // 2. Admin con 10,000 fantasma y 0 en ledger -> debe quedar en 0.00
        $wAdmin = Wallet::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'currency' => 'BOB',
            'balance_available' => 10000.00, 'balance_pending' => 0.00, 'balance_withdrawn' => 0.00,
        ]);

        // 3. Dropshipper con 8,736 en saldo y -1,264 en ledger -> debe quedar en 0.00 con regularización auditable
        $wDrop = Wallet::create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->dropshipperA->id, 'currency' => 'BOB',
            'balance_available' => 8736.00, 'balance_pending' => 0.00, 'balance_withdrawn' => 2000.00,
        ]);
        \App\Models\WalletTransaction::create([
            'tenant_id' => $this->tenant->id, 'wallet_id' => $wDrop->id,
            'transaction_type' => 'order_cod_reimbursement', 'amount' => 736.00, 'balance_after' => 736.00,
            'description' => 'Cobro COD real',
        ]);
        \App\Models\WalletTransaction::create([
            'tenant_id' => $this->tenant->id, 'wallet_id' => $wDrop->id,
            'transaction_type' => 'withdrawal', 'amount' => -2000.00, 'balance_after' => 8736.00,
            'description' => 'Retiro de prueba sobre saldo demo',
        ]);

        // Auditoría previa debe detectar las 3 discrepancias (exit code 1)
        $this->assertEquals(1, \Illuminate\Support\Facades\Artisan::call('audit:reconcile-ledgers'));

        // Ejecutar --sync-to-ledger
        $this->assertEquals(0, \Illuminate\Support\Facades\Artisan::call('audit:reconcile-ledgers', ['--sync-to-ledger' => true]));

        $this->assertEquals(320.00, (float) $wProv->fresh()->balance_available);
        $this->assertEquals(0.00, (float) $wAdmin->fresh()->balance_available);
        $this->assertEquals(0.00, (float) $wDrop->fresh()->balance_available);

        // Segunda auditoría debe dar 0 discrepancias (Zero Drift)
        $this->assertEquals(0, \Illuminate\Support\Facades\Artisan::call('audit:reconcile-ledgers'));
    }
}
