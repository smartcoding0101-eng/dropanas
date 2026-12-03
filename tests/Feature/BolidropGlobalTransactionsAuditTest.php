<?php

namespace Tests\Feature;

use App\Models\BankSettlementBatch;
use App\Models\Carrier;
use App\Models\CarrierCoverage;
use App\Models\Category;
use App\Models\FinancialSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreIntegration;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Warehouse;
use App\Models\WarehouseInventory;
use App\Services\Finance\BankSettlementService;
use App\Services\Finance\CarrierSettlementService;
use App\Services\Finance\OrderPrepaymentService;
use App\Services\Finance\WalletTopupService;
use App\Services\Finance\WalletWithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BolidropGlobalTransactionsAuditTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $provider;
    protected User $dropshipper;
    protected User $otherDropshipper;
    protected User $carrierUser;
    protected Carrier $carrier;
    protected Category $category;
    protected Warehouse $warehouse;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->tenant = Tenant::create([
            'code'          => 'bolidrop_audit_global',
            'company_name'  => 'Bolidrop Bolivia S.R.L.',
            'legal_nit'     => '1020304050',
            'country_code'  => 'BO',
            'currency_code' => 'BOB',
            'domain'        => 'bolidrop.test',
            'support_email' => 'admin@bolidrop.bo',
            'is_active'     => true,
        ]);

        $this->admin = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Admin Bolidrop',
            'email'     => 'admin-audit@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'tenant_admin',
            'is_active' => true,
        ]);

        $this->provider = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Proveedor Bolidrop',
            'email'     => 'prov-audit@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'provider',
            'is_active' => true,
        ]);

        $this->dropshipper = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Dropshipper Uno',
            'email'     => 'drop1-audit@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'dropshipper',
            'is_active' => true,
        ]);

        $this->otherDropshipper = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Dropshipper Dos',
            'email'     => 'drop2-audit@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'dropshipper',
            'is_active' => true,
        ]);

        $this->carrierUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Repartidor DEX Bolidrop',
            'email'     => 'carrier-audit@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'carrier',
            'is_active' => true,
        ]);

        $this->carrier = Carrier::create([
            'tenant_id'       => $this->tenant->id,
            'name'            => 'DEX Bolivia Express',
            'code'            => 'dex_bolivia',
            'has_cod_service' => true,
            'is_active'       => true,
        ]);

        CarrierCoverage::create([
            'tenant_id'         => $this->tenant->id,
            'carrier_id'        => $this->carrier->id,
            'department'        => 'Santa Cruz',
            'city'              => 'Santa Cruz de la Sierra',
            'base_shipping_bob' => 25.00,
            'estimated_days'    => 1,
        ]);

        $this->category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Tecnología',
            'slug'      => 'tecnologia-audit',
        ]);

        $this->warehouse = Warehouse::create([
            'tenant_id'   => $this->tenant->id,
            'provider_id' => $this->provider->id,
            'name'        => 'Bodega Bolidrop SCZ',
            'code'        => 'BOD-SCZ-AUD',
            'department'  => 'Santa Cruz',
            'city'        => 'Santa Cruz de la Sierra',
            'address'     => 'Av. Cristo Redentor Km 4',
            'is_active'   => true,
        ]);

        $this->product = Product::create([
            'tenant_id'           => $this->tenant->id,
            'provider_id'         => $this->provider->id,
            'category_id'         => $this->category->id,
            'name'                => 'Smartwatch Bolidrop Pro',
            'slug'                => 'smartwatch-bolidrop-pro',
            'sku'                 => 'SMW-BLD-001',
            'description'         => 'Reloj inteligente con garantía nacional.',
            'cost_price_bob'      => 100.00,
            'min_price_bob'       => 150.00,
            'max_price_bob'       => 260.00,
            'suggested_price_bob' => 200.00,
            'weight_kg'           => 0.3,
            'status'              => 'published',
            'is_cod_available'    => true,
        ]);

        WarehouseInventory::create([
            'tenant_id'       => $this->tenant->id,
            'warehouse_id'    => $this->warehouse->id,
            'product_id'      => $this->product->id,
            'stock_physical'  => 40,
            'stock_reserved'  => 0,
            'stock_available' => 40,
            'visible_public'  => true,
            'visible_sellers' => true,
        ]);
    }

    public function test_full_fintech_lifecycle_maintains_strict_zero_drift_without_fix_flag(): void
    {
        // 1. Recarga (Topup) de Bs. 500 al dropshipper y aprobación por Admin
        $topupService = app(WalletTopupService::class);
        $topup = $topupService->requestTopup($this->dropshipper, 500.00, 'qr_simple', 'BCP', 'REF-BLD-001');
        $topupService->approveTopup($topup, $this->admin);

        // 2. Compra/Venta COD con prepago obligatorio (Costo 100 + Flete 25 + Fee 5 = 130 Bs debitados)
        $orderRes = $this->actingAs($this->dropshipper, 'sanctum')->postJson('/api/v1/orders', [
            'warehouse_id'        => $this->warehouse->id,
            'carrier_code'        => 'dex_bolivia',
            'customer_name'       => 'Carlos Méndez',
            'customer_phone'      => '+591 71122334',
            'shipping_department' => 'Santa Cruz',
            'shipping_city'       => 'Santa Cruz de la Sierra',
            'shipping_address'    => 'Equipetrol Calle 5 #120',
            'payment_method'      => 'cash_on_delivery_bob',
            'items'               => [[
                'product_id'        => $this->product->id,
                'quantity'          => 1,
                'selling_price_bob' => 200.00,
            ]],
        ]);
        $orderRes->assertStatus(201);
        $order = Order::findOrFail($orderRes->json('data.order.id'));

        // Marcar entregado (sin settlement directo, simulando ruta courier COD)
        $order->update(['status' => 'delivered', 'delivered_at' => now()]);

        // 3. Rendición del courier reteniendo su flete en mano (200 cobrado - 25 flete = 175 depósito neto)
        $carrierSettlementService = app(CarrierSettlementService::class);
        $settlement = $carrierSettlementService->submitRouteSettlement(
            carrier: $this->carrierUser,
            orderIds: [$order->id],
            totalCollected: 200.00,
            feesEarned: 25.00,
            netDeposit: 175.00,
            paymentMethod: 'bank_transfer',
            depositRef: 'DEP-BLD-999'
        );

        // 4. Aprobación Clearing House por Admin (dispersa a Dropshipper, Proveedor y registra doble partida al Courier)
        $carrierSettlementService->approveSettlement($settlement, $this->admin);

        // 5. Retiro parcial del Dropshipper (Bs. 150) y aprobación por Admin
        $withdrawalService = app(WalletWithdrawalService::class);
        $withdrawal = $withdrawalService->requestWithdrawal($this->dropshipper, 150.00, [
            'payout_method'    => 'bank_transfer',
            'beneficiary_name' => 'Dropshipper Uno',
            'bank_name'        => 'BNB',
            'account_number'   => '100-555666',
        ]);
        $withdrawalService->approveWithdrawal($withdrawal, $this->admin, 'TRF-BNB-7788');

        // 6. Verificar saldos exactos:
        // Dropshipper: 500 (topup) - 130 (prepago) + 200 (COD) - 150 (retiro) = 420.00 disponible, 150.00 retirado
        $sellerWallet = Wallet::where('user_id', $this->dropshipper->id)->firstOrFail();
        $this->assertEquals(420.00, (float) $sellerWallet->balance_available);
        $this->assertEquals(150.00, (float) $sellerWallet->balance_withdrawn);

        // Proveedor: 100 (costo) - 5 (fee Bolidrop) = 95.00 disponible
        $providerWallet = Wallet::where('user_id', $this->provider->id)->firstOrFail();
        $this->assertEquals(95.00, (float) $providerWallet->balance_available);

        // Courier: flete retenido en calle -> balance virtual 0.00 Y suma del ledger = +25 - 25 = 0.00 (Zero Drift!)
        $carrierWallet = Wallet::where('user_id', $this->carrierUser->id)->firstOrFail();
        $this->assertEquals(0.00, (float) $carrierWallet->balance_available);
        $this->assertEquals(0.00, (float) $carrierWallet->transactions()->sum('amount'));

        // 7. Ejecutar comando oficial SIN --fix: debe aprobar con Zero Drift 100% real
        $exitCode = Artisan::call('audit:reconcile-ledgers', ['--tenant_id' => $this->tenant->id]);
        $output = Artisan::output();
        $this->assertSame(0, $exitCode, "La auditoría Zero-Drift falló:\n{$output}");
        $this->assertStringContainsString('Zero Drift', $output);
        $this->assertStringContainsString('QA AUDIT PASSED', $output);
    }

    public function test_carrier_settlement_rejects_manipulated_net_deposit(): void
    {
        $order = Order::create([
            'tenant_id'               => $this->tenant->id,
            'dropshipper_id'          => $this->dropshipper->id,
            'warehouse_id'            => $this->warehouse->id,
            'carrier_id'              => $this->carrier->id,
            'order_number'            => 'BO-TAMPER-001',
            'customer_name'           => 'Cliente Test',
            'customer_phone'          => '70000001',
            'shipping_department'     => 'Santa Cruz',
            'shipping_city'           => 'Santa Cruz',
            'shipping_address'        => 'Calle 1',
            'total_amount_bob'        => 200.00,
            'cost_amount_bob'         => 100.00,
            'shipping_fee_bob'        => 25.00,
            'platform_fee_bob'        => 10.00,
            'platform_fee_seller_bob' => 5.00,
            'platform_fee_provider_bob' => 5.00,
            'dropshipper_profit_bob'  => 70.00,
            'status'                  => 'delivered',
            'payment_method'          => 'cash_on_delivery_bob',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('El depósito neto declarado');

        app(CarrierSettlementService::class)->submitRouteSettlement(
            carrier: $this->carrierUser,
            orderIds: [$order->id],
            totalCollected: 200.00,
            feesEarned: 25.00,
            netDeposit: 10.00, // Monto manipulado (debería ser 175 o 200)
        );
    }

    public function test_order_show_blocks_idor_from_other_dropshipper(): void
    {
        $order = Order::create([
            'tenant_id'           => $this->tenant->id,
            'dropshipper_id'      => $this->dropshipper->id,
            'warehouse_id'        => $this->warehouse->id,
            'carrier_id'          => $this->carrier->id,
            'order_number'        => 'BO-IDOR-001',
            'customer_name'       => 'Cliente Privado',
            'customer_phone'      => '79999999',
            'shipping_department' => 'Santa Cruz',
            'shipping_city'       => 'Santa Cruz',
            'shipping_address'    => 'Dirección Secreta',
            'total_amount_bob'    => 200.00,
            'cost_amount_bob'     => 100.00,
            'shipping_fee_bob'    => 25.00,
            'platform_fee_bob'    => 5.00,
            'dropshipper_profit_bob' => 70.00,
            'status'              => 'pending_confirmation',
            'payment_method'      => 'cash_on_delivery_bob',
        ]);

        // Otro dropshipper NO puede ver el pedido
        $this->actingAs($this->otherDropshipper, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertStatus(403);

        // El dueño y el admin sí pueden
        $this->actingAs($this->dropshipper, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk();
    }

    public function test_bank_settlement_batch_enforces_state_machine_and_ignores_zero_amount_rows(): void
    {
        $wallet = Wallet::create([
            'tenant_id'         => $this->tenant->id,
            'user_id'           => $this->dropshipper->id,
            'currency'          => 'BOB',
            'balance_available' => 0.00,
            'balance_pending'   => 100.00,
            'balance_withdrawn' => 0.00,
        ]);

        // Un débito real (-100) y un asiento informativo (0)
        WalletTransaction::create([
            'tenant_id'        => $this->tenant->id,
            'wallet_id'        => $wallet->id,
            'transaction_type' => 'withdrawal',
            'amount'           => -100.00,
            'balance_after'    => 0.00,
            'description'      => 'Retiro real',
        ]);

        WalletTransaction::create([
            'tenant_id'        => $this->tenant->id,
            'wallet_id'        => $wallet->id,
            'transaction_type' => 'withdrawal',
            'amount'           => 0.00,
            'balance_after'    => 0.00,
            'description'      => 'Asiento informativo completado',
        ]);

        $service = app(BankSettlementService::class);
        $batch = $service->createBatch($this->tenant->id, 'BNB', $this->admin);

        $this->assertSame(1, $batch->total_withdrawals_count);
        $this->assertEquals(100.00, (float) $batch->total_amount_bob);

        $completed = $service->completeBatch($batch, 'REF-BNB-001');
        $this->assertSame(BankSettlementBatch::STATUS_COMPLETED, $completed->status);

        // No debe permitir rechazar un lote ya completado (prevención de doble desembolso)
        $this->expectException(\RuntimeException::class);
        $service->rejectBatch($completed, 'Intento inválido tras pago');
    }

    public function test_shopify_webhook_creates_order_with_real_columns_idempotency_and_hmac(): void
    {
        $integration = StoreIntegration::create([
            'tenant_id'      => $this->tenant->id,
            'dropshipper_id' => $this->dropshipper->id,
            'platform'       => 'shopify',
            'store_name'     => 'Tienda Bolidrop SCZ',
            'store_url'      => 'https://tienda.bolidrop.bo',
            'api_secret'     => 'super_secret_hmac_key',
            'webhook_secret' => 'whsec_test_bolidrop_001',
            'auto_dispatch'  => true,
            'is_active'      => true,
        ]);

        $payload = [
            'id'           => 99887766,
            'order_number' => 1042,
            'name'         => '#1042',
            'total_price'  => '200.00',
            'shipping_address' => [
                'first_name' => 'Ana',
                'last_name'  => 'Torrez',
                'phone'      => '+591 75544332',
                'province'   => 'Santa Cruz',
                'city'       => 'Santa Cruz de la Sierra',
                'address1'   => 'Av. Busch #320',
            ],
            'line_items' => [[
                'sku'      => 'SMW-BLD-001',
                'title'    => 'Smartwatch Bolidrop Pro',
                'quantity' => 1,
                'price'    => '200.00',
            ]],
        ];

        // 1. Firma HMAC inválida -> 401
        $this->withHeaders([
            'X-Shopify-Topic'       => 'orders/create',
            'X-Shopify-Hmac-Sha256' => 'invalid-signature',
        ])->postJson("/api/v1/webhooks/shopify/{$integration->webhook_secret}", $payload)
            ->assertStatus(401);

        // 2. Payload válido -> crea pedido usando columnas reales y guía DEX
        $rawBody = json_encode($payload);
        $validHmac = base64_encode(hash_hmac('sha256', $rawBody, $integration->api_secret, true));

        $res1 = $this->call(
            'POST',
            "/api/v1/webhooks/shopify/{$integration->webhook_secret}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE'                => 'application/json',
                'HTTP_ACCEPT'                 => 'application/json',
                'HTTP_X_SHOPIFY_TOPIC'        => 'orders/create',
                'HTTP_X_SHOPIFY_HMAC_SHA256'  => $validHmac,
            ],
            $rawBody
        );
        $res1->assertOk();
        $this->assertSame('processed', $res1->json('data.status'));
        $orderId = $res1->json('data.order_id');
        $this->assertNotNull($orderId);

        $createdOrder = Order::findOrFail($orderId);
        $this->assertEquals(100.00, (float) $createdOrder->cost_amount_bob);
        $this->assertNotEmpty($createdOrder->tracking_number);

        // 3. Reintento del mismo webhook -> idempotencia (NO duplica pedido)
        $res2 = $this->call(
            'POST',
            "/api/v1/webhooks/shopify/{$integration->webhook_secret}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE'                => 'application/json',
                'HTTP_ACCEPT'                 => 'application/json',
                'HTTP_X_SHOPIFY_TOPIC'        => 'orders/create',
                'HTTP_X_SHOPIFY_HMAC_SHA256'  => $validHmac,
            ],
            $rawBody
        );
        $res2->assertOk();
        $this->assertSame('ignored', $res2->json('data.status'));
        $this->assertSame($orderId, $res2->json('data.order_id'));
        $this->assertSame(1, Order::where('order_number', 'SHP-1042')->count());
    }

    public function test_public_tracking_rejects_empty_prefix_wildcard_and_system_is_branded_bolidrop(): void
    {
        // Tracking con prefijo vacío "BO-" NO debe retornar pedidos aleatorios
        $this->getJson('/api/v1/tracking/BO-')->assertStatus(404);

        // FinancialSetting predeterminado está 100% centrado en Bolidrop
        $settings = FinancialSetting::forTenant($this->tenant->id);
        $this->assertStringContainsString('Bolidrop', $settings->bank_account_name);
        $this->assertStringNotContainsStringIgnoringCase('dropana', $settings->bank_account_name);
        $this->assertStringNotContainsStringIgnoringCase('dropana', (string) $settings->recharge_instructions);
        $this->assertStringNotContainsStringIgnoringCase('dropana', $settings->getEffectiveQrImageUrl());

        // Mensaje de saldo insuficiente centrado en Bolidrop
        $order = Order::create([
            'tenant_id'           => $this->tenant->id,
            'dropshipper_id'      => $this->otherDropshipper->id,
            'warehouse_id'        => $this->warehouse->id,
            'carrier_id'          => $this->carrier->id,
            'order_number'        => 'BO-BRAND-001',
            'customer_name'       => 'Cliente',
            'customer_phone'      => '70000002',
            'shipping_department' => 'Santa Cruz',
            'shipping_city'       => 'Santa Cruz',
            'shipping_address'    => 'Calle 2',
            'total_amount_bob'    => 200.00,
            'cost_amount_bob'     => 100.00,
            'shipping_fee_bob'    => 25.00,
            'platform_fee_bob'    => 5.00,
            'dropshipper_profit_bob' => 70.00,
            'status'              => 'pending_confirmation',
            'payment_method'      => 'cash_on_delivery_bob',
        ]);

        try {
            app(OrderPrepaymentService::class)->processPrepayment($order);
            $this->fail('Debía lanzar excepción por saldo insuficiente.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Bolidrop', $e->getMessage());
            $this->assertStringNotContainsStringIgnoringCase('dropana', $e->getMessage());
        }
    }
}
