<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryKardex;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductWarehouseAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $providerA;
    protected User $providerB;
    protected User $dropshipper;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code'         => 'BOLIDROP_TEST',
            'company_name' => 'Bolidrop Bolivia Test S.R.L.',
            'legal_nit'    => '1029384756',
            'domain'       => 'bolidrop.test',
            'is_active'    => true,
        ]);

        $this->admin = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Admin Bolidrop',
            'email'     => 'admin@bolidrop.test',
            'password'  => bcrypt('password123'),
            'role'      => 'tenant_admin',
            'is_active' => true,
        ]);

        $this->providerA = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Proveedor A Mayorista',
            'email'     => 'proveedora@bolidrop.test',
            'password'  => bcrypt('password123'),
            'role'      => 'provider',
            'is_active' => true,
        ]);

        $this->providerB = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Proveedor B Mayorista',
            'email'     => 'proveedorb@bolidrop.test',
            'password'  => bcrypt('password123'),
            'role'      => 'provider',
            'is_active' => true,
        ]);

        $this->dropshipper = User::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Dropshipper Emprendedor',
            'email'     => 'seller@bolidrop.test',
            'password'  => bcrypt('password123'),
            'role'      => 'dropshipper',
            'is_active' => true,
        ]);

        $this->category = Category::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Tecnología',
            'slug'      => 'tecnologia',
        ]);
    }

    protected function createWarehouse(string $code, string $name, string $department, string $city, ?string $providerId): Warehouse
    {
        return Warehouse::create([
            'tenant_id'   => $this->tenant->id,
            'provider_id' => $providerId,
            'name'        => $name,
            'code'        => $code,
            'department'  => $department,
            'city'        => $city,
            'address'     => 'Av. Principal #123',
            'is_active'   => true,
        ]);
    }

    public function test_single_product_can_be_created_and_assigned_to_eight_warehouses_with_one_image(): void
    {
        Storage::fake('public');

        $departments = [
            ['SCZ', 'Santa Cruz', 'Santa Cruz de la Sierra'],
            ['LPZ', 'La Paz', 'La Paz'],
            ['CBB', 'Cochabamba', 'Cochabamba'],
            ['ORU', 'Oruro', 'Oruro'],
            ['PTS', 'Potosí', 'Potosí'],
            ['TJA', 'Tarija', 'Tarija'],
            ['CHQ', 'Chuquisaca', 'Sucre'],
            ['BNI', 'Beni', 'Trinidad'],
        ];

        $warehouses = [];
        foreach ($departments as $i => [$code, $dept, $city]) {
            // 7 almacenes propios del proveedor + 1 almacén central del Admin (provider_id = null)
            $ownerId = $i === 7 ? null : $this->providerA->id;
            $warehouses[] = $this->createWarehouse("WH-{$code}-01", "Bodega {$dept}", $dept, $city, $ownerId);
        }

        $assignments = array_map(fn (Warehouse $wh) => [
            'warehouse_id' => $wh->id,
            'stock'        => 15,
        ], $warehouses);

        $image = UploadedFile::fake()->create('audifonos_pro.jpg', 120, 'image/jpeg');

        $response = $this->actingAs($this->providerA)->post('/products', [
            'category_id'           => $this->category->id,
            'name'                  => 'Audífonos Bluetooth Pro Max',
            'sku'                   => 'AUD-PRO-MAX-01',
            'cost_price_bob'        => 50,
            'min_price_bob'         => 70,
            'suggested_price_bob'   => 120,
            'weight_kg'             => 0.25,
            'image'                 => $image,
            'warehouse_assignments' => json_encode($assignments),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201);

        // Solo 1 registro en products y 1 archivo de imagen físico
        $this->assertEquals(1, Product::count());
        $this->assertCount(1, Storage::disk('public')->files('products'));

        // Pero 8 filas en warehouse_inventories (15 uds * 8 = 120 uds totales)
        $product = Product::first();
        $this->assertEquals(8, $product->warehouseInventories()->count());
        $this->assertEquals(120, $product->total_available_stock);
        $this->assertEquals(8, $product->warehouses()->count());
        $this->assertEquals(8, InventoryKardex::where('product_id', $product->id)->count());

        // Validar que /catalogo muestra 1 sola tarjeta y los departamentos dinámicos (Oruro, Potosí, Tarija, Beni...)
        $catalogRes = $this->actingAs($this->dropshipper)->get('/catalogo');
        $catalogRes->assertStatus(200);
        $catalogRes->assertSee('Audífonos Bluetooth Pro Max');
        $catalogRes->assertSee('8 almacenes • 120 uds');
        $catalogRes->assertSee('Oruro');
        $catalogRes->assertSee('Tarija');
        $catalogRes->assertSee('Beni');
    }

    public function test_profile_authorization_rules_for_warehouse_assignment(): void
    {
        $whProviderA = $this->createWarehouse('WH-A-01', 'Bodega Propia A', 'Santa Cruz', 'Santa Cruz', $this->providerA->id);
        $whCentral   = $this->createWarehouse('WH-ADM-01', 'Megabodega Central Admin', 'La Paz', 'La Paz', null);
        $whProviderB = $this->createWarehouse('WH-B-01', 'Bodega Privada B', 'Cochabamba', 'Cochabamba', $this->providerB->id);

        $productA = Product::create([
            'tenant_id'           => $this->tenant->id,
            'provider_id'         => $this->providerA->id,
            'category_id'         => $this->category->id,
            'name'                => 'Smartwatch Ultra',
            'slug'                => 'smartwatch-ultra-1001',
            'sku'                 => 'SMW-ULTRA-01',
            'cost_price_bob'      => 80,
            'min_price_bob'       => 110,
            'suggested_price_bob' => 160,
            'status'              => 'published',
            'is_cod_available'    => true,
        ]);

        // Proveedor A puede asignar a su propia bodega y a la bodega central del Admin
        $okRes = $this->actingAs($this->providerA)->postJson("/products/{$productA->id}/warehouses/sync", [
            'assignments' => [
                ['warehouse_id' => $whProviderA->id, 'stock_physical' => 25],
                ['warehouse_id' => $whCentral->id, 'stock_physical' => 10],
            ],
        ]);
        $okRes->assertStatus(200);
        $this->assertEquals(2, $productA->warehouseInventories()->count());

        // Proveedor A NO puede asignar a la bodega privada de Proveedor B
        $deniedWhRes = $this->actingAs($this->providerA)->postJson("/products/{$productA->id}/warehouses/sync", [
            'assignments' => [
                ['warehouse_id' => $whProviderB->id, 'stock_physical' => 5],
            ],
        ]);
        $deniedWhRes->assertStatus(422);

        // Proveedor B NO puede gestionar el producto de Proveedor A
        $deniedProdRes = $this->actingAs($this->providerB)->getJson("/products/{$productA->id}/warehouses");
        $deniedProdRes->assertStatus(403);

        // Admin SÍ puede asignar el producto de Proveedor A a cualquier almacén (incluido el de Proveedor B)
        $adminRes = $this->actingAs($this->admin)->postJson("/products/{$productA->id}/warehouses/sync", [
            'assignments' => [
                ['warehouse_id' => $whProviderB->id, 'stock_physical' => 12],
            ],
        ]);
        $adminRes->assertStatus(200);
        $this->assertEquals(3, $productA->warehouseInventories()->count());
    }

    public function test_reassign_warehouse_moves_stock_records_kardex_and_optionally_detaches_origin(): void
    {
        $whScz = $this->createWarehouse('WH-SCZ-01', 'Bodega SCZ', 'Santa Cruz', 'Santa Cruz', $this->providerA->id);
        $whOru = $this->createWarehouse('WH-ORU-01', 'Bodega Oruro', 'Oruro', 'Oruro', $this->providerA->id);

        $product = Product::create([
            'tenant_id'           => $this->tenant->id,
            'provider_id'         => $this->providerA->id,
            'category_id'         => $this->category->id,
            'name'                => 'Licuadora Portátil USB',
            'slug'                => 'licuadora-usb-1002',
            'sku'                 => 'LIC-USB-01',
            'cost_price_bob'      => 40,
            'min_price_bob'       => 60,
            'suggested_price_bob' => 95,
            'status'              => 'published',
            'is_cod_available'    => true,
        ]);

        WarehouseInventory::create([
            'tenant_id'       => $this->tenant->id,
            'warehouse_id'    => $whScz->id,
            'product_id'      => $product->id,
            'stock_physical'  => 30,
            'stock_reserved'  => 0,
            'stock_available' => 30,
        ]);

        $res = $this->actingAs($this->providerA)->postJson("/products/{$product->id}/warehouses/reassign", [
            'from_warehouse_id'      => $whScz->id,
            'to_warehouse_id'        => $whOru->id,
            'quantity'               => 30,
            'detach_origin_if_empty' => true,
            'notes'                  => 'Traslado total a sucursal Oruro',
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('data.moved_quantity', 30);
        $res->assertJsonPath('data.origin_detached', true);

        // El producto sigue siendo único, el origen se retiró al quedar en 0, destino tiene 30 uds
        $this->assertEquals(1, Product::count());
        $this->assertDatabaseMissing('warehouse_inventories', [
            'warehouse_id' => $whScz->id,
            'product_id'   => $product->id,
        ]);
        $this->assertDatabaseHas('warehouse_inventories', [
            'warehouse_id'    => $whOru->id,
            'product_id'      => $product->id,
            'stock_physical'  => 30,
            'stock_available' => 30,
        ]);
        $this->assertEquals(1, StockTransfer::where('product_id', $product->id)->count());
        $this->assertEquals(2, InventoryKardex::where('product_id', $product->id)->count());
    }

    public function test_assign_existing_product_from_warehouse_endpoint_and_prevent_duplicate_sku(): void
    {
        $wh1 = $this->createWarehouse('WH-TJA-01', 'Bodega Tarija', 'Tarija', 'Tarija', $this->providerA->id);

        $product = Product::create([
            'tenant_id'           => $this->tenant->id,
            'provider_id'         => $this->providerA->id,
            'category_id'         => $this->category->id,
            'name'                => 'Cámara WiFi 360',
            'slug'                => 'camara-wifi-360',
            'sku'                 => 'CAM-WIFI-360',
            'cost_price_bob'      => 70,
            'min_price_bob'       => 95,
            'suggested_price_bob' => 150,
            'status'              => 'published',
            'is_cod_available'    => true,
        ]);

        // Intentar duplicar SKU en POST /products debe devolver 422 claro
        $dupRes = $this->actingAs($this->providerA)->postJson('/products', [
            'category_id'         => $this->category->id,
            'name'                => 'Cámara WiFi 360 Copia',
            'sku'                 => 'CAM-WIFI-360',
            'cost_price_bob'      => 70,
            'min_price_bob'       => 95,
            'suggested_price_bob' => 150,
        ]);
        $dupRes->assertStatus(422);
        $dupRes->assertJsonValidationErrors(['sku']);

        // Asignar producto existente directamente al almacén sin duplicar ficha
        $assignRes = $this->actingAs($this->providerA)->postJson("/warehouses/{$wh1->id}/products/assign", [
            'items' => [
                ['product_id' => $product->id, 'stock' => 20],
            ],
        ]);
        $assignRes->assertStatus(201);
        $this->assertEquals(1, Product::count());
        $this->assertDatabaseHas('warehouse_inventories', [
            'warehouse_id'    => $wh1->id,
            'product_id'      => $product->id,
            'stock_available' => 20,
        ]);

        // No debe permitir desvincular mientras tenga stock > 0
        $detachBlocked = $this->actingAs($this->providerA)->deleteJson("/products/{$product->id}/warehouses/{$wh1->id}");
        $detachBlocked->assertStatus(422);

        // Bajar a 0 y desvincular limpiamente
        $this->actingAs($this->providerA)->postJson("/products/{$product->id}/warehouses/sync", [
            'assignments' => [
                ['warehouse_id' => $wh1->id, 'stock_physical' => 0],
            ],
        ])->assertStatus(200);

        $detachOk = $this->actingAs($this->providerA)->deleteJson("/products/{$product->id}/warehouses/{$wh1->id}");
        $detachOk->assertStatus(200);
        $this->assertEquals(1, Product::count());
        $this->assertEquals(0, $product->warehouseInventories()->count());
    }

    public function test_api_products_filters_by_department_and_warehouse_without_sql_error(): void
    {
        $whScz = $this->createWarehouse('WH-SCZ-99', 'Bodega SCZ', 'Santa Cruz', 'Santa Cruz', $this->providerA->id);
        $whPts = $this->createWarehouse('WH-PTS-99', 'Bodega Potosí', 'Potosí', 'Potosí', $this->providerA->id);

        $p1 = Product::create([
            'tenant_id'           => $this->tenant->id,
            'provider_id'         => $this->providerA->id,
            'category_id'         => $this->category->id,
            'name'                => 'Producto Potosí Exclusivo',
            'slug'                => 'producto-potosi',
            'sku'                 => 'PTS-001',
            'cost_price_bob'      => 30,
            'min_price_bob'       => 45,
            'suggested_price_bob' => 80,
            'status'              => 'published',
            'is_cod_available'    => true,
        ]);

        WarehouseInventory::create([
            'tenant_id'       => $this->tenant->id,
            'warehouse_id'    => $whPts->id,
            'product_id'      => $p1->id,
            'stock_physical'  => 10,
            'stock_reserved'  => 0,
            'stock_available' => 10,
        ]);

        $resDept = $this->getJson('/api/v1/products?department=Potosí');
        $resDept->assertStatus(200);
        $this->assertCount(1, $resDept->json('data.data'));

        $resOtherWh = $this->getJson("/api/v1/products?warehouse_id={$whScz->id}&in_stock=1");
        $resOtherWh->assertStatus(200);
        $this->assertCount(0, $resOtherWh->json('data.data'));
    }

    public function test_deduplicate_products_command_consolidates_eight_duplicate_products_into_one_master(): void
    {
        Storage::fake('public');

        $depts = ['Santa Cruz', 'La Paz', 'Cochabamba', 'Oruro', 'Potosí', 'Tarija', 'Chuquisaca', 'Beni'];
        foreach ($depts as $idx => $dept) {
            $wh = $this->createWarehouse("WH-D{$idx}", "Almacén {$dept}", $dept, $dept, $this->providerA->id);
            $imgPath = "products/dup_img_{$idx}.jpg";
            Storage::disk('public')->put($imgPath, "img-{$idx}");

            $prod = Product::create([
                'tenant_id'           => $this->tenant->id,
                'provider_id'         => $this->providerA->id,
                'category_id'         => $this->category->id,
                'name'                => '  Reloj Inteligente   Pro  ', // Espacios extra para validar normalización
                'slug'                => "reloj-pro-{$idx}",
                'sku'                 => "REL-PRO-{$idx}",
                'cost_price_bob'      => 60,
                'min_price_bob'       => 80,
                'suggested_price_bob' => 130,
                'status'              => 'published',
                'is_cod_available'    => true,
                'images'              => ['/storage/' . $imgPath],
            ]);

            $inv = WarehouseInventory::create([
                'tenant_id'       => $this->tenant->id,
                'warehouse_id'    => $wh->id,
                'product_id'      => $prod->id,
                'stock_physical'  => 10,
                'stock_reserved'  => 0,
                'stock_available' => 10,
            ]);

            InventoryKardex::create([
                'tenant_id'              => $this->tenant->id,
                'warehouse_id'           => $wh->id,
                'product_id'             => $prod->id,
                'user_id'                => $this->providerA->id,
                'movement_category'      => 'inbound',
                'movement_type'          => 'opening_balance',
                'reference_type'         => 'audit',
                'reference_id'           => $inv->id,
                'document_number'        => "INI-{$idx}",
                'quantity'               => 10,
                'unit_cost_bob'          => 60,
                'total_cost_bob'         => 600,
                'stock_physical_before'  => 0,
                'stock_physical_after'   => 10,
                'stock_reserved_before'  => 0,
                'stock_reserved_after'   => 0,
                'stock_available_before' => 0,
                'stock_available_after'  => 10,
                'condition'              => 'optimal',
            ]);
        }

        $this->assertEquals(8, Product::count());
        $this->assertCount(8, Storage::disk('public')->files('products'));

        // Dry-run no debe modificar nada
        $exitDry = Artisan::call('products:deduplicate', ['--dry-run' => true]);
        $this->assertEquals(0, $exitDry);
        $this->assertEquals(8, Product::count());

        // Ejecución real con limpieza de imágenes huérfanas
        $exitForce = Artisan::call('products:deduplicate', ['--force' => true, '--delete-orphan-images' => true]);
        $this->assertEquals(0, $exitForce);

        // Resultado: 1 producto maestro, 1 sola imagen en disco, 8 almacenes y 80 uds intactas, 8 registros de Kardex apuntando al maestro
        $this->assertEquals(1, Product::count());
        $this->assertCount(1, Storage::disk('public')->files('products'));

        $master = Product::first();
        $this->assertEquals(8, $master->warehouseInventories()->count());
        $this->assertEquals(80, $master->total_available_stock);
        $this->assertEquals(8, InventoryKardex::where('product_id', $master->id)->count());
    }

    public function test_catalog_never_renders_duplicate_product_cards_even_if_duplicates_exist_in_db(): void
    {
        $wh1 = $this->createWarehouse('WH-C1', 'Almacén SCZ', 'Santa Cruz', 'Santa Cruz', $this->providerA->id);
        $wh2 = $this->createWarehouse('WH-C2', 'Almacén LPZ', 'La Paz', 'La Paz', $this->providerA->id);
        $wh3 = $this->createWarehouse('WH-C3', 'Almacén CBB', 'Cochabamba', 'Cochabamba', $this->providerA->id);

        foreach ([
            ['Audífono Inalámbrico X', 'AUD-X-1', $wh1, 10],
            ['Audifono Inalambrico X', 'AUD-X-2', $wh2, 15],
            ['  AUDÍFONO  INALÁMBRICO X ', 'AUD-X-3', $wh3, 20],
        ] as [$name, $sku, $wh, $stock]) {
            $p = Product::create([
                'tenant_id'           => $this->tenant->id,
                'provider_id'         => $this->providerA->id,
                'category_id'         => $this->category->id,
                'name'                => $name,
                'slug'                => \Illuminate\Support\Str::slug($name) . '-' . rand(100, 999),
                'sku'                 => $sku,
                'cost_price_bob'      => 50,
                'min_price_bob'       => 70,
                'suggested_price_bob' => 110,
                'status'              => 'published',
                'is_cod_available'    => true,
                'images'              => ['/storage/products/single.jpg'],
            ]);

            WarehouseInventory::create([
                'tenant_id'       => $this->tenant->id,
                'warehouse_id'    => $wh->id,
                'product_id'      => $p->id,
                'stock_physical'  => $stock,
                'stock_reserved'  => 0,
                'stock_available' => $stock,
            ]);
        }

        $res = $this->actingAs($this->dropshipper)->get('/catalogo');
        $res->assertStatus(200);
        // Debe mostrar 1 sola tarjeta consolidada con 3 almacenes y 45 uds totales
        $res->assertSee('3 almacenes • 45 uds');
        $this->assertEquals(1, substr_count($res->getContent(), 'Almacenes (3)'));
    }

    public function test_creating_product_with_existing_name_reuses_product_and_assigns_warehouse_without_duplicating_image(): void
    {
        Storage::fake('public');

        $wh1 = $this->createWarehouse('WH-R1', 'Bodega Uno', 'Santa Cruz', 'Santa Cruz', $this->providerA->id);
        $wh2 = $this->createWarehouse('WH-R2', 'Bodega Dos', 'Oruro', 'Oruro', $this->providerA->id);

        $img1 = UploadedFile::fake()->create('foto1.jpg', 100, 'image/jpeg');
        $img2 = UploadedFile::fake()->create('foto2.jpg', 100, 'image/jpeg');

        // Primera creación en Bodega Uno
        $this->actingAs($this->providerA)->post('/products', [
            'category_id'          => $this->category->id,
            'name'                 => 'Lámpara Solar LED',
            'sku'                  => 'LAMP-SOL-01',
            'cost_price_bob'       => 35,
            'min_price_bob'        => 50,
            'suggested_price_bob'  => 85,
            'image'                => $img1,
            'initial_warehouse_id' => $wh1->id,
            'initial_stock'        => 20,
        ], ['Accept' => 'application/json'])->assertStatus(201);

        // Segunda petición con el mismo nombre (sin tildes / otro SKU) para Bodega Dos
        $res2 = $this->actingAs($this->providerA)->post('/products', [
            'category_id'          => $this->category->id,
            'name'                 => 'Lampara Solar LED',
            'sku'                  => 'LAMP-SOL-02',
            'cost_price_bob'       => 35,
            'min_price_bob'        => 50,
            'suggested_price_bob'  => 85,
            'image'                => $img2,
            'initial_warehouse_id' => $wh2->id,
            'initial_stock'        => 30,
        ], ['Accept' => 'application/json']);

        $res2->assertStatus(200);
        $res2->assertJsonPath('reused_existing', true);

        // Sigue existiendo 1 solo producto y 1 sola imagen física, pero con 2 almacenes (20 + 30 = 50 uds)
        $this->assertEquals(1, Product::count());
        $this->assertCount(1, Storage::disk('public')->files('products'));
        $product = Product::first();
        $this->assertEquals(2, $product->warehouseInventories()->count());
        $this->assertEquals(50, $product->total_available_stock);
    }

    public function test_admin_can_deduplicate_products_from_web_button_and_non_admin_is_blocked(): void
    {
        $wh1 = $this->createWarehouse('WH-W1', 'Bodega Web 1', 'Santa Cruz', 'Santa Cruz', $this->providerA->id);
        $wh2 = $this->createWarehouse('WH-W2', 'Bodega Web 2', 'La Paz', 'La Paz', $this->providerA->id);

        foreach ([['Termo Acero', 'TER-1', $wh1], ['Termo Acero', 'TER-2', $wh2]] as [$name, $sku, $wh]) {
            $p = Product::create([
                'tenant_id'           => $this->tenant->id,
                'provider_id'         => $this->providerA->id,
                'category_id'         => $this->category->id,
                'name'                => $name,
                'slug'                => 'termo-' . $sku,
                'sku'                 => $sku,
                'cost_price_bob'      => 40,
                'min_price_bob'       => 60,
                'suggested_price_bob' => 90,
                'status'              => 'published',
                'is_cod_available'    => true,
            ]);
            WarehouseInventory::create([
                'tenant_id'       => $this->tenant->id,
                'warehouse_id'    => $wh->id,
                'product_id'      => $p->id,
                'stock_physical'  => 10,
                'stock_reserved'  => 0,
                'stock_available' => 10,
            ]);
        }

        // Dropshipper recibe 403
        $this->actingAs($this->dropshipper)->post('/panel/admin/deduplicate-products')->assertStatus(403);
        $this->assertEquals(2, Product::count());

        // Admin consolida a 1 producto con 2 almacenes
        $this->actingAs($this->admin)->post('/panel/admin/deduplicate-products')->assertRedirect('/panel/admin');
        $this->assertEquals(1, Product::count());
        $this->assertEquals(2, Product::first()->warehouseInventories()->count());
    }
}
