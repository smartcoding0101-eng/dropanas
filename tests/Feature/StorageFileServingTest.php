<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class StorageFileServingTest extends TestCase
{
    protected string $testDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testDir = storage_path('app/public/topups/test-tenant');
        if (!File::isDirectory($this->testDir)) {
            File::makeDirectory($this->testDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (File::isDirectory(storage_path('app/public/topups/test-tenant'))) {
            File::deleteDirectory(storage_path('app/public/topups/test-tenant'));
        }

        parent::tearDown();
    }

    public function test_topup_receipt_can_be_viewed_without_403_forbidden(): void
    {
        $filePath = $this->testDir . '/receipt_test.jpg';
        File::put($filePath, 'fake image content');

        $response = $this->get('/storage/topups/test-tenant/receipt_test.jpg');

        $response->assertStatus(200);
        $this->assertEquals('fake image content', $response->streamedContent());
    }

    public function test_non_existent_file_returns_404_not_403(): void
    {
        $response = $this->get('/storage/topups/test-tenant/non_existent.jpg');

        $response->assertStatus(404);
    }

    public function test_path_traversal_is_blocked_and_returns_404(): void
    {
        $response = $this->get('/storage/../../.env');

        $response->assertStatus(404);
    }
}
