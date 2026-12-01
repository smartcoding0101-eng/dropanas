<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\CarrierCoverage;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Warehouse;
use App\Models\WarehouseInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPricingVisibilityAndRangeTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $provider;
    protected User $dropshipper;
    protected User $carrierUser;
    protected Category $category;
    protected Warehouse $warehouse;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code'          => 'BOLIDROP-PRC',
            'company_name'  => 'Bolidrop Bolivia Test',
            'legal_nit'     => '123456789',
            'country_code'  => 'BO',
            'currency_code' => 'BOB',
            'domain'        => 'pricing.test',
            'support_email' => 'soporte@bolidrop.bo',
            'is_active'     => true,
        ]);

        $this->provider = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Proveedor Test',
            'email'     => 'prov-pricing@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'provider',
            'is_active' => true,
        ]);

        $this->dropshipper = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Dropshipper Test',
            'email'     => 'drop-pricing@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'dropshipper',
            'is_active' => true,
        ]);

        $this->carrierUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Carrier Test',
            'email'     => 'carrier-pricing@bolidrop.bo',
            'password'  => bcrypt('password'),
            'role'      => 'carrier',
            'is_active' => true,
        ]);

        Wallet::create([
            'tenant_id'         => $this->tenant->id,
            'user_id'           => $this->dropshipper->id,
            'currency'          => 'BOB',
            'balance_available' => 500.00,
            'balance_pending'   => 0.00,
            'balance_withdrawn' => 0.00,
        ]);

        $this->category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Salud y Bienestar',
            'slug'      => 'salud-bienestar-pricing',
        ]);

        $this->warehouse = Warehouse::create([
            'tenant_id'   => $this->tenant->id,
            'provider_id' => $this->provider->id,
            'name'        => 'Bodega Central SCZ',
            'code'        => 'BOD-SCZ-PRC',
            'department'  => 'Santa Cruz',
            'city'        => 'Santa Cruz de la Sierra',
            'address'     => 'Av. Banzer Km 3',
            'is_active'   => true,
        ]);

        $this->product = Product::create([
            'tenant_id'           => $this->tenant->id,
            'provider_id'         => $this->provider->id,
            'category_id'         => $this->category->id,
            'name'                => 'Colágeno Hidrolizado Premium',
            'slug'                => 'colageno-hidrolizado-premium',
            'sku'                 => 'COL-PRM-001',
            'description'         => 'Suplemento natural de alta rotación.',
            'cost_price_bob'      => 77.50,
            'min_price_bob'       => 110.00,
            'max_price_bob'       => 180.00,
            'suggested_price_bob' => 145.00,
            'weight_kg'           => 0.4,
            'status'              => 'published',
            'is_cod_available'    => true,
        ]);

        WarehouseInventory::create([
            'tenant_id'       => $this->tenant->id,
            'warehouse_id'    => $this->warehouse->id,
            'product_id'      => $this->product->id,
            'stock_physical'  => 50,
            'stock_reserved'  => 0,
            'stock_available' => 50,
            'visible_public'  => true,
            'visible_sellers' => true,
        ]);
    }

    public function test_public_api_hides_wholesale_cost_but_exposes_min_max_range(): void
    {
        $listRes = $this->getJson('/api/v1/products');
        $listRes->assertOk();
        $item = $listRes->json('data.data.0');
        $this->assertArrayNotHasKey('cost_price_bob', $item);
        $this->assertEquals(110.00, (float) $item['min_price_bob']);
        $this->assertEquals(180.00, (float) $item['max_price_bob']);
        $this->assertEquals(145.00, (float) $item['suggested_price_bob']);

        $showRes = $this->getJson("/api/v1/products/{$this->product->id}");
        $showRes->assertOk();
        $this->assertArrayNotHasKey('cost_price_bob', $showRes->json('data'));
        $this->assertEquals(180.00, (float) $showRes->json('data.max_price_bob'));
    }

    public function test_authenticated_dropshipper_sees_base_cost_and_min_max_range_in_api_catalog_and_checkout(): void
    {
        // API autenticada sí incluye cost_price_bob y max_price_bob
        $apiRes = $this->actingAs($this->dropshipper, 'sanctum')->getJson("/api/v1/products/{$this->product->id}");
        $apiRes->assertOk();
        $this->assertEquals(77.50, (float) $apiRes->json('data.cost_price_bob'));
        $this->assertEquals(180.00, (float) $apiRes->json('data.max_price_bob'));

        // Catálogo web para dropshipper muestra Tu Costo Base, Rango Mín-Máx y Ganancia
        $catalogRes = $this->actingAs($this->dropshipper)->get('/catalogo');
        $catalogRes->assertOk()
            ->assertSee('Tu Costo Base (Proveedor):')
            ->assertSee('77.50 BOB')
            ->assertSee('Rango de Venta (Mín – Máx):')
            ->assertSee('110.00 – 180.00 BOB')
            ->assertSee('Ganancia Estimada');

        // Checkout incluye max_price en el payload JS y la alerta preventiva
        $checkoutRes = $this->actingAs($this->dropshipper)->get('/checkout-demo');
        $checkoutRes->assertOk()
            ->assertSee('Aviso preventivo:');
        $checkoutProducts = collect($checkoutRes->viewData('productsJson'));
        $found = $checkoutProducts->firstWhere('id', (string) $this->product->id);
        $this->assertNotNull($found);
        $this->assertEquals(77.50, (float) $found['cost']);
        $this->assertEquals(180.00, (float) $found['max_price']);
    }

    public function test_carrier_role_cannot_see_wholesale_cost_in_catalog_or_api(): void
    {
        $catalogRes = $this->actingAs($this->carrierUser)->get('/catalogo');
        $catalogRes->assertOk()
            ->assertDontSee('Tu Costo Base (Proveedor):')
            ->assertDontSee('77.50')
            ->assertSee('110.00 – 180.00 BOB')
            ->assertSee('Costo base y ganancia exclusivos para Dropshippers verificados.');

        $apiRes = $this->actingAs($this->carrierUser, 'sanctum')->getJson("/api/v1/products/{$this->product->id}");
        $apiRes->assertOk();
        $this->assertArrayNotHasKey('cost_price_bob', $apiRes->json('data'));
    }

    public function test_provider_can_create_update_and_clear_optional_max_price_with_validation(): void
    {
        // Rechazar si max_price_bob < min_price_bob
        $invalidRes = $this->actingAs($this->provider, 'sanctum')->postJson('/api/v1/products', [
            'category_id'         => $this->category->id,
            'name'                => 'Producto Rango Inválido',
            'sku'                 => 'INV-MAX-001',
            'cost_price_bob'      => 100,
            'min_price_bob'       => 130,
            'suggested_price_bob' => 160,
            'max_price_bob'       => 120,
        ]);
        $invalidRes->assertStatus(422)->assertJsonValidationErrors(['max_price_bob']);

        // Crear con max_price_bob válido
        $createRes = $this->actingAs($this->provider, 'sanctum')->postJson('/api/v1/products', [
            'category_id'         => $this->category->id,
            'name'                => 'Producto Rango Válido',
            'sku'                 => 'VAL-MAX-001',
            'cost_price_bob'      => 100,
            'min_price_bob'       => 130,
            'suggested_price_bob' => 170,
            'max_price_bob'       => 220,
        ]);
        $createRes->assertStatus(201);
        $productId = $createRes->json('data.id');
        $this->assertEquals(220.00, (float) Product::find($productId)->max_price_bob);

        // Limpiar max_price_bob a vacío (null) al editar
        $clearRes = $this->actingAs($this->provider, 'sanctum')->putJson("/api/v1/products/{$productId}", [
            'category_id'         => $this->category->id,
            'name'                => 'Producto Rango Válido',
            'sku'                 => 'VAL-MAX-001',
            'cost_price_bob'      => 100,
            'min_price_bob'       => 130,
            'suggested_price_bob' => 170,
            'max_price_bob'       => '',
        ]);
        $clearRes->assertOk();
        $this->assertNull(Product::find($productId)->max_price_bob);
    }

    public function test_order_allows_selling_above_max_price_but_blocks_below_min_price(): void
    {
        $carrier = Carrier::create([
            'tenant_id'       => $this->tenant->id,
            'name'            => 'DEX Bolivia Express',
            'code'            => 'dex_bolivia',
            'has_cod_service' => true,
            'is_active'       => true,
        ]);

        CarrierCoverage::create([
            'tenant_id'         => $this->tenant->id,
            'carrier_id'        => $carrier->id,
            'department'        => 'Santa Cruz',
            'city'              => 'Santa Cruz de la Sierra',
            'base_shipping_bob' => 20.00,
            'estimated_days'    => 1,
        ]);

        // 1. Por debajo del mínimo (100 < 110) -> bloqueo estricto 422
        $belowMin = $this->actingAs($this->dropshipper, 'sanctum')->postJson('/api/v1/orders', [
            'warehouse_id'        => $this->warehouse->id,
            'carrier_code'        => 'dex_bolivia',
            'customer_name'       => 'Cliente Prueba',
            'customer_phone'      => '70011223',
            'shipping_department' => 'Santa Cruz',
            'shipping_city'       => 'Santa Cruz de la Sierra',
            'shipping_address'    => 'Av. Cristo Redentor 100',
            'payment_method'      => 'cash_on_delivery_bob',
            'items'               => [[
                'product_id'        => $this->product->id,
                'quantity'          => 1,
                'selling_price_bob' => 100.00,
            ]],
        ]);
        $belowMin->assertStatus(422);

        // 2. Por encima del máximo recomendado (210 > 180) -> permitido (alerta preventiva, no bloqueo)
        $aboveMax = $this->actingAs($this->dropshipper, 'sanctum')->postJson('/api/v1/orders', [
            'warehouse_id'        => $this->warehouse->id,
            'carrier_code'        => 'dex_bolivia',
            'customer_name'       => 'Cliente Premium',
            'customer_phone'      => '70011224',
            'shipping_department' => 'Santa Cruz',
            'shipping_city'       => 'Santa Cruz de la Sierra',
            'shipping_address'    => 'Equipetrol Norte 200',
            'payment_method'      => 'cash_on_delivery_bob',
            'items'               => [[
                'product_id'        => $this->product->id,
                'quantity'          => 1,
                'selling_price_bob' => 210.00,
            ]],
        ]);
        $aboveMax->assertStatus(201);
        $this->assertEquals(210.00, (float) $aboveMax->json('data.order.total_amount_bob'));
    }
}
