<?php

namespace Tests\Feature;

use App\Models\FinancialSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTopup;
use App\Models\WalletWithdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProviderWalletTopupAndWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $provider;
    protected User $dropshipper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'id'           => '01a1b1b4-6928-70ba-8267-4008635cb1d0',
            'code'         => 'BOLIDROP_BO',
            'company_name' => 'Bolidrop Bolivia COD',
            'legal_nit'    => '1029384756',
            'domain'       => 'bolidrop.bo',
            'is_active'    => true,
        ]);

        $this->admin = User::create([
            'id'        => '01a1b1b4-6c03-7243-93fa-9bfac18945f0',
            'tenant_id' => $this->tenant->id,
            'name'      => 'Administrador Bolidrop',
            'email'     => 'admin@bolidrop.bo',
            'password'  => bcrypt('password123'),
            'role'      => 'tenant_admin',
            'is_active' => true,
        ]);

        $this->provider = User::create([
            'id'        => '01a1b1b4-6e4f-72f7-a218-6c721127dede',
            'tenant_id' => $this->tenant->id,
            'name'      => 'Importadora Mayorista Bolidrop',
            'email'     => 'proveedor@bolidrop.bo',
            'password'  => bcrypt('password123'),
            'role'      => 'provider',
            'is_active' => true,
        ]);

        $this->dropshipper = User::create([
            'id'        => '01a1b1b4-708b-7119-a1da-02a8cc143289',
            'tenant_id' => $this->tenant->id,
            'name'      => 'Vendedor Emprendedor Bolidrop',
            'email'     => 'dropshipper@bolidrop.bo',
            'password'  => bcrypt('password123'),
            'role'      => 'dropshipper',
            'is_active' => true,
        ]);

        // Crear billetera para el proveedor con 500 Bs disponibles
        Wallet::create([
            'tenant_id'         => $this->tenant->id,
            'user_id'           => $this->provider->id,
            'currency'          => 'BOB',
            'balance_available' => 500.00,
            'balance_pending'   => 0.00,
            'balance_withdrawn' => 0.00,
        ]);

        FinancialSetting::create([
            'tenant_id'                => $this->tenant->id,
            'seller_commission_bob'    => 5.00,
            'provider_commission_bob'  => 5.00,
            'bank_account_name'        => 'Dropana Bolivia S.R.L.',
            'bank_name'                => 'Banco Nacional de Bolivia / BCP (QR Simple)',
            'bank_account_number'      => '1000-482910-BOB',
            'admin_notification_email' => 'admin@bolidrop.bo',
            'recharge_instructions'    => 'Paga vía QR Simple oficial y sube comprobante.',
        ]);
    }

    /**
     * Test 1: El proveedor mayorista puede enviar una solicitud de recarga de saldo
     * usando amount o amount_bob con comprobante bancario.
     */
    public function test_provider_can_submit_wallet_topup_request(): void
    {
        Storage::fake('public');

        $receipt = UploadedFile::fake()->create('deposito_mayorista.jpg', 300, 'image/jpeg');

        $response = $this->actingAs($this->provider)->post('/wallet/topups', [
            'amount'         => 350.00,
            'payment_method' => 'qr_simple',
            'bank_name'      => 'Banco Unión / QR ACH',
            'bank_reference' => 'REF-MAYORISTA-001',
            'receipt'        => $receipt,
            'notes'          => 'Recarga de inventario mayorista',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $this->assertDatabaseHas('wallet_topups', [
            'user_id'        => $this->provider->id,
            'amount_bob'     => 350.00,
            'payment_method' => 'qr_simple',
            'bank_reference' => 'REF-MAYORISTA-001',
            'status'         => 'pending',
        ]);
    }

    /**
     * Test 2: Si el formulario envía amount_bob (legacy o web), se normaliza correctamente y se crea la recarga.
     */
    public function test_topup_normalizes_amount_bob_input(): void
    {
        $response = $this->actingAs($this->provider)->post('/wallet/topups', [
            'amount'         => '',
            'amount_bob'     => '250.00',
            'payment_method' => 'bank_transfer',
            'bank_name'      => 'Banco BCP',
            'bank_reference' => 'TRANSFER-9988',
        ]);

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('wallet_topups', [
            'user_id'        => $this->provider->id,
            'amount_bob'     => 250.00,
            'payment_method' => 'bank_transfer',
            'status'         => 'pending',
        ]);
    }

    /**
     * Test 3: El proveedor mayorista puede enviar una solicitud de retiro bancario.
     */
    public function test_provider_can_submit_wallet_withdrawal_request(): void
    {
        $response = $this->actingAs($this->provider)->postJson('/wallet/withdraw', [
            'amount'         => 150.00,
            'payout_method'  => 'bank_transfer',
            'bank_name'      => 'Banco Unión',
            'account_number' => '100000491823',
            'account_holder' => 'Importadora Mayorista Bolidrop',
            'document_id'    => '7829103 SC',
            'notes'          => 'Retiro de utilidades mayoristas',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('wallet_withdrawals', [
            'user_id'          => $this->provider->id,
            'amount_bob'       => 150.00,
            'beneficiary_name' => 'Importadora Mayorista Bolidrop',
            'status'           => 'pending',
        ]);

        // Verificar que el saldo disponible se congela a saldo pendiente
        $wallet = Wallet::where('user_id', $this->provider->id)->first();
        $this->assertEquals(350.00, (float) $wallet->balance_available);
        $this->assertEquals(150.00, (float) $wallet->balance_pending);
    }

    /**
     * Test 4: El Administrador ve la solicitud de recarga del proveedor en /admin/recargas (tab=topups).
     */
    public function test_admin_sees_provider_topup_in_recargas_dashboard(): void
    {
        $wallet = Wallet::where('user_id', $this->provider->id)->first();

        $topup = WalletTopup::create([
            'tenant_id'       => $this->tenant->id,
            'user_id'         => $this->provider->id,
            'wallet_id'       => $wallet->id,
            'topup_number'    => 'REC-PROV-001',
            'amount_bob'      => 450.00,
            'payment_method'  => 'qr_simple',
            'bank_reference'  => 'QR-PROV-999',
            'status'          => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/recargas?tab=topups');

        $response->assertStatus(200);
        $response->assertSee('REC-PROV-001');
        $response->assertSee('Importadora Mayorista Bolidrop');
        $response->assertSee('450.00');
    }

    /**
     * Test 5: El Administrador ve la solicitud de retiro del proveedor en /admin/recargas (tab=withdrawals).
     */
    public function test_admin_sees_provider_withdrawal_in_recargas_dashboard(): void
    {
        $wallet = Wallet::where('user_id', $this->provider->id)->first();

        $withdrawal = WalletWithdrawal::create([
            'tenant_id'         => $this->tenant->id,
            'user_id'           => $this->provider->id,
            'wallet_id'         => $wallet->id,
            'withdrawal_number' => 'RET-PROV-001',
            'amount_bob'        => 200.00,
            'payout_method'     => 'bank_transfer',
            'beneficiary_name'  => 'Importadora Mayorista Bolidrop',
            'bank_name'         => 'Banco Unión',
            'account_number'    => '100000491823',
            'status'            => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/recargas?tab=withdrawals');

        $response->assertStatus(200);
        $response->assertSee('RET-PROV-001');
        $response->assertSee('Importadora Mayorista Bolidrop');
        $response->assertSee('200.00');
    }

    /**
     * Test 6: El Administrador ve TANTO la recarga como el retiro del proveedor en /panel/admin.
     */
    public function test_admin_sees_both_topup_and_withdrawal_in_panel_admin(): void
    {
        $wallet = Wallet::where('user_id', $this->provider->id)->first();

        WalletTopup::create([
            'tenant_id'       => $this->tenant->id,
            'user_id'         => $this->provider->id,
            'wallet_id'       => $wallet->id,
            'topup_number'    => 'REC-PANEL-01',
            'amount_bob'      => 800.00,
            'payment_method'  => 'qr_simple',
            'bank_reference'  => 'QR-ADMIN-PANEL',
            'status'          => 'pending',
        ]);

        WalletWithdrawal::create([
            'tenant_id'         => $this->tenant->id,
            'user_id'           => $this->provider->id,
            'wallet_id'         => $wallet->id,
            'withdrawal_number' => 'RET-PANEL-01',
            'amount_bob'        => 300.00,
            'payout_method'     => 'bank_transfer',
            'beneficiary_name'  => 'Importadora Mayorista Bolidrop',
            'bank_name'         => 'Banco Unión',
            'account_number'    => '100000491823',
            'status'            => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->get('/panel/admin');

        $response->assertStatus(200);
        $response->assertSee('Bolidrop FinTech Central Clearing House');
        $response->assertSee('REC-PANEL-01');
        $response->assertSee('RET-PANEL-01');
        $response->assertSee('Retiros Pendientes');
        $response->assertSee('Recargas Pendientes');
    }

    /**
     * Test 7: El Administrador puede aprobar la recarga del proveedor y su saldo se acredita en tiempo real.
     */
    public function test_admin_can_approve_provider_topup(): void
    {
        $wallet = Wallet::where('user_id', $this->provider->id)->first();

        $topup = WalletTopup::create([
            'tenant_id'       => $this->tenant->id,
            'user_id'         => $this->provider->id,
            'wallet_id'       => $wallet->id,
            'topup_number'    => 'REC-TO-APPROVE-01',
            'amount_bob'      => 600.00,
            'payment_method'  => 'qr_simple',
            'bank_reference'  => 'REF-BCP-APPROVED',
            'status'          => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->post("/admin/recargas/{$topup->id}/approve", [
            'notes' => 'Comprobante verificado con extracto bancario BNB',
        ]);

        $response->assertSessionHasNoErrors();

        $topup->refresh();
        $this->assertEquals('approved', $topup->status);
        $this->assertEquals($this->admin->id, $topup->approved_by_id);

        // Saldo previo: 500 Bs + 600 Bs recarga = 1100 Bs
        $wallet = Wallet::where('user_id', $this->provider->id)->first();
        $this->assertEquals(1100.00, (float) $wallet->balance_available);
    }

    /**
     * Test 8: El Administrador puede aprobar el retiro del proveedor.
     */
    public function test_admin_can_approve_provider_withdrawal(): void
    {
        // Proveedor solicita retiro de 100 Bs
        $this->actingAs($this->provider)->postJson('/wallet/withdraw', [
            'amount'         => 100.00,
            'payout_method'  => 'bank_transfer',
            'bank_name'      => 'Banco Unión',
            'account_number' => '100000491823',
            'account_holder' => 'Importadora Mayorista Bolidrop',
            'document_id'    => '7829103 SC',
        ]);

        $withdrawal = WalletWithdrawal::where('user_id', $this->provider->id)->latest()->first();

        $response = $this->actingAs($this->admin)->post("/admin/recargas/withdrawals/{$withdrawal->id}/approve", [
            'transfer_reference' => 'TRANSF-BNB-998811',
            'admin_notes'        => 'Transferencia realizada con éxito por banca por internet',
        ]);

        $response->assertSessionHasNoErrors();

        $withdrawal->refresh();
        $this->assertEquals('completed', $withdrawal->status);
        $this->assertEquals('TRANSF-BNB-998811', $withdrawal->transfer_reference);

        $wallet = Wallet::where('user_id', $this->provider->id)->first();
        $this->assertEquals(400.00, (float) $wallet->balance_available);
        $this->assertEquals(0.00, (float) $wallet->balance_pending);
        $this->assertEquals(100.00, (float) $wallet->balance_withdrawn);
    }

    /**
     * Test 9: El panel del proveedor (/panel/proveedor) contiene los elementos de recarga y retiro.
     */
    public function test_provider_panel_displays_topup_and_withdrawal_elements(): void
    {
        $response = $this->actingAs($this->provider)->get('/panel/proveedor');

        $response->assertStatus(200);
        $response->assertSee('Recargar Saldo (QR / Banco)');
        $response->assertSee('Solicitar Retiro a Cuenta Bancaria');
        $response->assertSee('Recargar Billetera Mayorista Bolidrop');
        $response->assertSee('Estado de Mis Solicitudes de Fondos');
    }
}
