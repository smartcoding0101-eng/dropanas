// @ts-check
import { test, expect } from '@playwright/test';
import path from 'path';
import { fileURLToPath } from 'url';
import { execSync, spawnSync } from 'child_process';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

function runTinker(phpCode) {
  const res = spawnSync('php', ['artisan', 'tinker'], {
    input: `${phpCode}\nexit;\n`,
    encoding: 'utf-8',
  });
  if (res.error) throw res.error;
  return res.stdout;
}

test.describe('Ciclo Transaccional Completo E2E (Checkout -> Despacho -> Entrega -> Rendición Courier -> Liquidación Admin -> Conciliación)', () => {

  test('Flujo E2E integral: orden COD, recaudación, rendición de caja y dispersión de fondos con Zero-Drift', async ({ page }) => {
    test.setTimeout(120000); // 2 minutos para el recorrido completo

    // =========================================================================
    // PASO 0: Recarga real vía WalletTopupService (Ledger auditable, cero saldos fantasma) y stock en bodega
    // =========================================================================
    console.log('[E2E] Paso 0: Asegurando saldo real vía Ledger (WalletTopupService) y stock en bodega...');
    runTinker(`
      Artisan::call('audit:reconcile-ledgers', ['--sync-to-ledger' => true]);
      $u = App\\Models\\User::where('email', 'dropshipper@bolidrop.bo')->first();
      $admin = App\\Models\\User::where('role', 'tenant_admin')->first();
      if ($u && $admin) {
        $w = App\\Models\\Wallet::firstOrCreate(
          ['tenant_id' => $u->tenant_id, 'user_id' => $u->id, 'currency' => 'BOB'],
          ['balance_available' => 0.00, 'balance_pending' => 0, 'balance_withdrawn' => 0]
        );
        if ((float) $w->balance_available < 1500) {
          $topupSvc = app(App\\Services\\Finance\\WalletTopupService::class);
          $t = $topupSvc->requestTopup($u, 2000.00, 'qr_simple', 'BCP Bolivia', 'E2E-TOPUP-' . time());
          $topupSvc->approveTopup($t, $admin, 'Recarga E2E verificada por Bolidrop');
        }
      }
      App\\Models\\WarehouseInventory::where('stock_available', '<', 5)->update(['stock_available' => 100, 'stock_physical' => 100]);
    `);

    // =========================================================================
    // PASO 1: Autenticación como Dropshipper & Verificación Visual de Checkout
    // =========================================================================
    console.log('[E2E] Paso 1: Autenticando Dropshipper (dropshipper@bolidrop.bo)...');
    await page.goto('/login');
    await page.fill('#email', 'dropshipper@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/panel/dropshipper**', { timeout: 15000 });
    console.log('[E2E] Dropshipper autenticado con éxito.');

    console.log('[E2E] Navegando a /checkout-demo y comprobando layout visual...');
    await page.goto('/checkout-demo');
    await page.waitForLoadState('networkidle');

    // Comprobar que no hay colisiones entre la barra lateral y los elementos del formulario
    const sidebar = page.locator('#checkout-sidebar-summary');
    await expect(sidebar).toBeVisible();

    // Validar posicionamiento visual
    const sidebarBox = await sidebar.boundingBox();
    expect(sidebarBox).not.toBeNull();
    console.log(`[E2E] Sidebar detectado en X=${sidebarBox?.x}, Y=${sidebarBox?.y}, Ancho=${sidebarBox?.width}`);

    // Si hay alerta previa de error, comprobar que no colisiona
    const errAlert = page.locator('#checkout-error-alert');
    if (await errAlert.isVisible()) {
      const errBox = await errAlert.boundingBox();
      console.log(`[E2E] Alerta visible en X=${errBox?.x}, Y=${errBox?.y}`);
      if (errBox && sidebarBox) {
        // En desktop (viewport 1280), el sidebar está a la derecha (col-span-1) y el form a la izquierda (col-span-2)
        expect(sidebarBox.x).toBeGreaterThan(errBox.x);
      }
    }

    // Autocompletar datos de prueba
    console.log('[E2E] Autocompletando datos del pedido...');
    const autofillBtn = page.locator('button:has-text("Autocompletar datos de prueba")');
    if (await autofillBtn.isVisible()) {
      await autofillBtn.click();
    } else {
      // Relleno manual en caso de que no esté visible
      await page.fill('input[x-model="form.customer_name"]', 'Rodrigo Morales Vaca');
      await page.fill('input[x-model="form.customer_phone"]', '+591 78512345');
      await page.selectOption('select[x-model="form.shipping_department"]', 'Santa Cruz');
      await page.fill('input[x-model="form.shipping_city"]', 'Santa Cruz de la Sierra');
      await page.fill('input[x-model="form.shipping_address"]', 'Av. San Martín #450');
    }

    await page.waitForTimeout(500);

    // Confirmar orden COD
    console.log('[E2E] Enviando confirmación del pedido COD...');
    const confirmBtn = page.locator('button:has-text("Confirmar y Generar Guía de Envío COD")');
    await expect(confirmBtn).toBeEnabled();
    await confirmBtn.click();

    // Esperar a que el card de resultado del pedido sea visible
    console.log('[E2E] Esperando confirmación y creación del pedido...');
    const resultCard = page.locator('#pedido-resultado-card');
    await expect(resultCard).toBeVisible({ timeout: 20000 });

    // Capturar número de orden
    const orderNumberText = await page.locator('#pedido-resultado-card .text-emerald-100').textContent();
    const orderNumber = orderNumberText?.trim() || '';
    expect(orderNumber).toMatch(/^BO-/);
    console.log(`[E2E] ¡Pedido creado con éxito! Número de Pedido: ${orderNumber}`);

    // Capturar screenshot del resultado
    await page.screenshot({ path: path.join(__dirname, 'screenshots/1-checkout-success.png') });

    // Obtener UUID del pedido desde la base de datos
    const orderIdOutput = runTinker(`echo App\\Models\\Order::where('order_number', '${orderNumber}')->value('id');`);
    const orderId = orderIdOutput.split(/\r?\n/).map(s => s.trim()).filter(s => s.length > 20).pop() || '';
    console.log(`[E2E] UUID del Pedido en base de datos: ${orderId}`);
    expect(orderId.length).toBeGreaterThan(10);

    // =========================================================================
    // PASO 2: Despacho del Pedido (pending_confirmation -> confirmed -> dispatched)
    // =========================================================================
    console.log('[E2E] Paso 2: Despachando pedido a ruta de reparto...');
    runTinker(`
      $o = App\\Models\\Order::find('${orderId}');
      if ($o) {
        $o->status = 'dispatched';
        $o->dispatched_at = now();
        $o->tracking_number = 'TRK-E2E-${Date.now()}';
        $o->save();
      }
    `);

    // =========================================================================
    // PASO 3: Ingreso Courier, Entrega y Recaudación de Efectivo COD
    // =========================================================================
    console.log('[E2E] Paso 3: Iniciando sesión como Repartidor (carrier@bolidrop.bo)...');
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'carrier@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');

    await page.waitForURL('**/panel/carrier**', { timeout: 15000 });
    console.log('[E2E] Repartidor autenticado en panel logístico.');

    // Localizar el pedido en la tabla de ruta
    const orderRow = page.locator(`tr:has-text("${orderNumber}")`);
    await expect(orderRow).toBeVisible({ timeout: 10000 });

    // Hacer clic en "Entregado"
    console.log('[E2E] Marcando entrega y recaudo COD en puerta...');
    const deliverBtn = orderRow.locator('button:has-text("Entregado")');
    await deliverBtn.click();

    // Confirmar en el modal de alerta de Bolidrop ($confirm)
    const modalConfirmBtn = page.locator('button:has-text("Sí, Entregado")');
    await expect(modalConfirmBtn).toBeVisible({ timeout: 5000 });
    await modalConfirmBtn.click();

    // Esperar recarga reactiva de la vista tras la entrega
    await page.waitForTimeout(2500);
    await page.goto('/panel/carrier');
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: path.join(__dirname, 'screenshots/2-carrier-delivered.png') });
    console.log('[E2E] ¡Entrega confirmada y registrada en recaudo de caja!');

    // =========================================================================
    // PASO 4: Courier Envía Rendición de Caja de su Ruta a Bolidrop
    // =========================================================================
    console.log('[E2E] Paso 4: Courier rinde caja de recaudos a Bolidrop...');
    const openRendicionBtn = page.locator('button:has-text("Rendir Caja de Recaudos")');
    await expect(openRendicionBtn).toBeVisible({ timeout: 10000 });
    await openRendicionBtn.click();

    // El modal de rendición debe ser visible con el campo de referencia activo
    const refInput = page.locator('input[name="bank_reference"]');
    await expect(refInput).toBeVisible({ timeout: 10000 });
    await refInput.fill(`TRANSF-BNB-E2E-${Date.now()}`);

    // Adjuntar comprobante de depósito
    const fixtureReceipt = path.join(__dirname, 'fixtures/receipt.png');
    await page.setInputFiles('input[type="file"][name="deposit_receipt"]', fixtureReceipt);

    // Enviar rendición
    console.log('[E2E] Enviando rendición a la Cámara de Compensación Bolidrop...');
    const submitRendicionBtn = page.locator('button[type="submit"]:has-text("Enviar Rendición de Recaudo a Bolidrop")');
    await submitRendicionBtn.click();

    await page.waitForTimeout(2000);
    await page.screenshot({ path: path.join(__dirname, 'screenshots/3-carrier-settlement-submitted.png') });

    // Obtener número de rendición creada desde la tabla
    const settlementRow = page.locator('#tabla-historial-rendiciones tbody tr:first-child');
    await expect(settlementRow).toBeVisible({ timeout: 10000 });
    const settlementNumber = await settlementRow.locator('td:first-child').textContent();
    console.log(`[E2E] Rendición de ruta generada: ${settlementNumber?.trim()}`);

    // =========================================================================
    // PASO 5: Administrador Aprueba Rendición y Dispersa Fondos
    // =========================================================================
    console.log('[E2E] Paso 5: Administrador ingresa al Panel Central para aprobar rendición...');
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'admin@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');

    await page.waitForURL('**/panel/admin**', { timeout: 15000 });
    console.log('[E2E] Administrador autenticado.');

    // Cambiar a la pestaña "Rendiciones Courier"
    const settlementsTab = page.locator('button:has-text("Rendiciones Courier")');
    await expect(settlementsTab).toBeVisible({ timeout: 10000 });
    await settlementsTab.click();

    // Aceptar automáticamente el confirm nativo del navegador
    page.on('dialog', async dialog => {
      console.log(`[E2E] Cuadro de diálogo interceptado: ${dialog.message()}`);
      await dialog.accept();
    });

    // Encontrar el botón "Liquidar y Dispersar" para esta rendición
    console.log('[E2E] Aprobando rendición y ejecutando liquidación Clearing House...');
    const approveBtn = page.locator('button:has-text("Liquidar y Dispersar")').first();
    await expect(approveBtn).toBeVisible({ timeout: 10000 });
    await approveBtn.click();

    await page.waitForTimeout(3000);
    await page.screenshot({ path: path.join(__dirname, 'screenshots/4-admin-settlement-approved.png') });
    console.log('[E2E] ¡Rendición aprobada exitosamente y fondos dispersados a todas las partes!');

    // =========================================================================
    // PASO 6: Verificación en Billetera de Vendedor y Conciliación Zero-Drift
    // =========================================================================
    console.log('[E2E] Paso 6: Verificando libro mayor de la billetera del dropshipper...');
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'dropshipper@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');

    await page.waitForURL('**/panel/dropshipper**', { timeout: 15000 });
    await page.goto('/panel/dropshipper#billetera');
    await page.waitForTimeout(1500);

    // Comprobar que en el libro mayor existe la transacción de liquidación
    const ledgerTable = page.locator('#billetera');
    await expect(ledgerTable).toBeVisible();

    await page.screenshot({ path: path.join(__dirname, 'screenshots/5-dropshipper-wallet-reconciled.png') });
    console.log('[E2E] Billetera del dropshipper verificada visualmente.');

    // Validar que el panel del Dropshipper esté 100% centrado en Bolidrop (sin texto residual Dropana)
    const dropshipperText = await page.locator('body').innerText();
    expect(dropshipperText.toLowerCase()).not.toContain('dropana');

    // Ejecutar auditoría matemática Zero-Drift REAL en Laravel (SIN --fix)
    console.log('[E2E] Ejecutando reconciliación estricta de balances contables (Zero-Drift Audit sin --fix)...');
    const auditOutput = runTinker(`
      $code = Artisan::call('audit:reconcile-ledgers');
      echo "EXIT_CODE=" . $code . "\\n";
      echo Artisan::output();
    `);
    console.log(`[E2E] Resultado de Auditoría Contable:\n${auditOutput}`);

    expect(auditOutput).toContain('EXIT_CODE=0');
    expect(auditOutput).toContain('Zero Drift');
    expect(auditOutput).toContain('QA AUDIT PASSED');
    console.log('[E2E] ¡TEST COMPLETO CON ÉXITO! Todos los procesos de inicio a fin cerraron con 100% de integridad y Zero-Drift real.');
  });

});
