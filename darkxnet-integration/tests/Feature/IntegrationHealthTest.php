<?php

namespace Tests\Feature;

use Tests\TestCase;

class IntegrationHealthTest extends TestCase
{
    public function test_health_response_reports_disabled_providers_without_credentials(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('service', 'DARKXNET CLOUD integration API')
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('providers.pnlcs.enabled', false)
            ->assertJsonPath('providers.coolify.enabled', false)
            ->assertJsonPath('providers.pelican.enabled', false);

        self::assertStringNotContainsString('secret', $response->getContent());
        self::assertStringNotContainsString('token', $response->getContent());
        self::assertStringNotContainsString('application_key', $response->getContent());
    }
}
