<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class StorageFileServingTest extends TestCase
{
    use RefreshDatabase;

    protected string $topupDir;
    protected string $productDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->topupDir = storage_path('app/public/topups/test-tenant');
        $this->productDir = storage_path('app/public/products');

        if (!File::isDirectory($this->topupDir)) {
            File::makeDirectory($this->topupDir, 0755, true);
        }
        if (!File::isDirectory($this->productDir)) {
            File::makeDirectory($this->productDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (File::isDirectory(storage_path('app/public/topups/test-tenant'))) {
            File::deleteDirectory(storage_path('app/public/topups/test-tenant'));
        }
        if (File::exists($this->productDir . '/public_product_test.jpg')) {
            File::delete($this->productDir . '/public_product_test.jpg');
        }

        parent::tearDown();
    }

    public function test_authenticated_user_can_view_topup_receipt_without_403_forbidden(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'dropshipper']);

        $filePath = $this->topupDir . '/receipt_test.jpg';
        File::put($filePath, 'fake image content');

        $response = $this->actingAs($user)->get('/storage/topups/test-tenant/receipt_test.jpg');

        $response->assertStatus(200);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertEquals('fake image content', $response->streamedContent());
    }

    public function test_unauthenticated_guest_is_blocked_from_private_financial_receipts(): void
    {
        $filePath = $this->topupDir . '/receipt_private.jpg';
        File::put($filePath, 'private bank receipt');

        $response = $this->get('/storage/topups/test-tenant/receipt_private.jpg');

        $response->assertStatus(403);
    }

    public function test_public_product_images_remain_accessible(): void
    {
        $filePath = $this->productDir . '/public_product_test.jpg';
        File::put($filePath, 'public product image');

        $response = $this->get('/storage/products/public_product_test.jpg');

        $response->assertStatus(200);
    }

    public function test_non_existent_file_returns_404(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'dropshipper']);

        $response = $this->actingAs($user)->get('/storage/topups/test-tenant/non_existent.jpg');

        $response->assertStatus(404);
    }

    public function test_path_traversal_is_blocked_and_returns_404(): void
    {
        $response = $this->get('/storage/../../.env');

        $response->assertStatus(404);
    }
}
