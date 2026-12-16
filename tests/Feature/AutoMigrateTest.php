<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AutoMigrateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->forgetMarkers(); // a local server may have left one behind
    }

    protected function tearDown(): void
    {
        $this->forgetMarkers();
        parent::tearDown();
    }

    private function forgetMarkers(): void
    {
        foreach (glob(storage_path('framework/cache/migrated-*')) ?: [] as $marker) {
            @unlink($marker);
        }
    }

    public function test_first_request_creates_the_tables_on_an_empty_database(): void
    {
        config(['raynuc.auto_migrate' => true]);
        $this->assertFalse(Schema::hasTable('plans'));

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database.migrated', true);

        $this->assertNotEmpty(glob(storage_path('framework/cache/migrated-*')));

        // Later requests skip the work and still succeed.
        $this->getJson('/api/v1/health')->assertOk();
    }

    public function test_it_can_be_turned_off(): void
    {
        config(['raynuc.auto_migrate' => false]);

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('database.migrated', false);
    }
}
