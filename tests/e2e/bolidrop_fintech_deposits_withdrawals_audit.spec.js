// @ts-check
import { test, expect } from '@playwright/test';
import path from 'path';
import { fileURLToPath } from 'url';
import { spawnSync } from 'child_process';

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

test.describe('Auditoría FinTech E2E Bolidrop: Depósitos, Retiros, RBAC y Consistencia de Marca', () => {

  test('Flujo real de Recarga (Depósito) -> Aprobación Admin -> Retiro -> Desembolso Admin + RBAC + Zero-Drift', async ({ page }) => {
    test.setTimeout(120000);

    // Asegurar estado contable limpio antes de iniciar
    runTinker(`Artisan::call('audit:reconcile-ledgers', ['--sync-to-ledger' => true]);`);

    const uniqueRef = `E2E-BCP-${Date.now()}`;
    const fixtureReceipt = path.join(__dirname, 'fixtures/receipt.png');

    // =========================================================================
    // 1. Login Dropshipper + Validación RBAC (bloqueo a rutas Admin) + Branding
    // =========================================================================
    await page.goto('/login');
    await page.fill('#email', 'dropshipper@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/panel/dropshipper**', { timeout: 15000 });

    // Verificar 0 fugas de "Dropana" en el panel del dropshipper
    const dropBody = await page.locator('body').innerText();
    expect(dropBody.toLowerCase()).not.toContain('dropana');

    // Verificar barrera RBAC: Dropshipper NO puede entrar a /panel/admin ni /admin/recargas
    const adminRes = await page.request.get('/panel/admin');
    expect(adminRes.status()).toBe(403);
    const recargasRes = await page.request.get('/admin/recargas');
    expect(recargasRes.status()).toBe(403);

    // =========================================================================
    // 2. Dropshipper solicita recarga (depósito) de Bs. 350 desde la UI real
    // =========================================================================
    const openTopupBtn = page.locator('button:has-text("Recargar")').first();
    await expect(openTopupBtn).toBeVisible({ timeout: 10000 });
    await openTopupBtn.click();

    await expect(page.locator('text=Recargar Billetera Bolidrop')).toBeVisible({ timeout: 10000 });

    // Llenar formulario de recarga dentro del modal
    const topupForm = page.locator('form[action*="/wallet/topup"]').first();
    await topupForm.locator('input[name="amount"], input[name="amount_bob"]').first().fill('350');
    const refField = topupForm.locator('input[name="bank_reference"]');
    if (await refField.count()) {
      await refField.first().fill(uniqueRef);
    }
    const receiptInput = topupForm.locator('input[type="file"][name="receipt"]');
    if (await receiptInput.count()) {
      await receiptInput.first().setInputFiles(fixtureReceipt);
    }
    await topupForm.locator('button[type="submit"]').click();
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(1000);

    // Verificar en BD que la recarga fue registrada como pending
    const topupIdOut = runTinker(`echo App\\Models\\WalletTopup::where('bank_reference', '${uniqueRef}')->value('id');`);
    const topupId = topupIdOut.split(/\r?\n/).map(s => s.trim()).filter(s => s.length > 20).pop() || '';
    expect(topupId.length).toBeGreaterThan(10);

    // =========================================================================
    // 3. Admin ingresa a /admin/recargas, verifica branding Bolidrop y aprueba recarga
    // =========================================================================
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'admin@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/panel/admin**', { timeout: 15000 });

    const adminBody = await page.locator('body').innerText();
    expect(adminBody.toLowerCase()).not.toContain('dropana');

    await page.goto('/admin/recargas');
    await page.waitForLoadState('networkidle');

    const recargasBody = await page.locator('body').innerText();
    expect(recargasBody.toLowerCase()).not.toContain('dropana');
    expect(recargasBody).toContain(uniqueRef);

    // Aceptar confirm nativo y aprobar la recarga específica
    page.on('dialog', async dialog => {
      await dialog.accept();
    });

    const approveTopupForm = page.locator(`form[action*="/admin/recargas/${topupId}/approve"]`).first();
    await expect(approveTopupForm).toBeVisible({ timeout: 10000 });
    await approveTopupForm.locator('button[type="submit"]').click();
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(1000);

    await page.screenshot({ path: path.join(__dirname, 'screenshots/6-admin-topup-approved-bolidrop.png') });

    const topupStatusOut = runTinker(`echo App\\Models\\WalletTopup::find('${topupId}')?->status;`);
    expect(topupStatusOut).toContain('approved');

    // =========================================================================
    // 4. Dropshipper solicita retiro de Bs. 120 y Admin lo desembolsa
    // =========================================================================
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'dropshipper@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/panel/dropshipper**', { timeout: 15000 });

    // Enviar solicitud de retiro vía endpoint web autenticado (mismo flujo del modal)
    const csrfToken = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const withdrawRes = await page.request.post('/wallet/withdraw', {
      headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfToken || '',
      },
      data: {
        amount: 120,
        payout_method: 'bank_transfer',
        beneficiary_name: 'Vendedor Bolidrop E2E',
        document_id: '8877665 SC',
        bank_name: 'Banco Nacional de Bolivia (BNB)',
        account_number: '100-998877-BOB',
      },
    });
    expect(withdrawRes.status()).toBe(200);
    const withdrawJson = await withdrawRes.json();
    expect(withdrawJson.status).toBe('success');
    const withdrawalId = withdrawJson.data.id;

    // Admin entra a pestaña Retiros y desembolsa el retiro
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'admin@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/panel/admin**', { timeout: 15000 });

    await page.goto('/admin/recargas?tab=withdrawals');
    await page.waitForLoadState('networkidle');
    const adminCsrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');

    const approveWdRes = await page.request.post(`/admin/recargas/withdrawals/${withdrawalId}/approve`, {
      headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': adminCsrf || '',
      },
      data: {
        transfer_reference: `TRF-E2E-${Date.now()}`,
        admin_notes: 'Desembolso E2E verificado Bolidrop',
      },
    });
    expect(approveWdRes.status()).toBe(200);
    await page.reload();
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: path.join(__dirname, 'screenshots/7-admin-withdrawal-completed-bolidrop.png') });

    // =========================================================================
    // 5. Verificar Panel Proveedor 100% Bolidrop y Auditoría Zero-Drift SIN --fix
    // =========================================================================
    await page.context().clearCookies();
    await page.goto('/login');
    await page.fill('#email', 'proveedor@bolidrop.bo');
    await page.fill('#password', 'password123');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/panel/proveedor**', { timeout: 15000 });

    const provBody = await page.locator('body').innerText();
    expect(provBody.toLowerCase()).not.toContain('dropana');

    const auditOutput = runTinker(`
      $code = Artisan::call('audit:reconcile-ledgers');
      echo "EXIT_CODE=" . $code . "\\n";
      echo Artisan::output();
    `);
    console.log(`[E2E FinTech Audit]\n${auditOutput}`);
    expect(auditOutput).toContain('EXIT_CODE=0');
    expect(auditOutput).toContain('Zero Drift');
    expect(auditOutput).toContain('QA AUDIT PASSED');
  });

});
