<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_reports_key_and_database_without_secrets(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('app_key', true)
            ->assertJsonPath('database.ok', true)
            ->assertJsonPath('database.migrated', true)
            ->assertJsonMissingPath('database.password');
    }

    public function test_cors_allows_vercel_preview_origins(): void
    {
        $this->options('/api/v1/stats', [], [
            'Origin' => 'https://raynuclearning-git-claude-platform-rayyanceos-projects.vercel.app',
            'Access-Control-Request-Method' => 'GET',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://raynuclearning-git-claude-platform-rayyanceos-projects.vercel.app');

        $this->options('/api/v1/stats', [], [
            'Origin' => 'https://evil.example.com',
            'Access-Control-Request-Method' => 'GET',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
