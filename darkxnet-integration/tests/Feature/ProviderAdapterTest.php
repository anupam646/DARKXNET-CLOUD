<?php

namespace Tests\Feature;

use App\Services\Coolify\CoolifyApiClient;
use App\Services\Pelican\PelicanApplicationApiClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ProviderAdapterTest extends TestCase
{
    public function test_coolify_read_adapter_uses_bearer_auth_and_returns_only_safe_application_fields(): void
    {
        Http::fake([
            'coolify.example.test/api/v1/applications/app-123' => Http::response([
                'uuid' => 'app-123',
                'name' => 'Customer Website',
                'status' => 'running',
                'fqdn' => 'site.example.test',
                'created_at' => '2026-12-31T12:00:00Z',
                'git_https_username' => 'internal-user',
                'manual_webhook_secret_github' => 'must-not-leak',
                'environment_variables' => ['SECRET_KEY' => 'must-not-leak'],
            ]),
        ]);
        $client = new CoolifyApiClient([
            'url' => 'https://coolify.example.test',
            'token' => 'server-side-test-token',
            'environment' => 'testing',
        ]);

        $application = $client->getApplication('app-123');

        self::assertSame([
            'uuid' => 'app-123',
            'name' => 'Customer Website',
            'status' => 'running',
            'fqdn' => 'site.example.test',
            'created_at' => '2026-12-31T12:00:00Z',
        ], $application);
        Http::assertSent(static fn (Request $request): bool => $request->url()
            === 'https://coolify.example.test/api/v1/applications/app-123'
            && $request->hasHeader('Authorization', 'Bearer server-side-test-token'));
    }

    public function test_coolify_adapter_rejects_bad_ids_and_does_not_echo_provider_error_bodies(): void
    {
        Http::fake([
            'coolify.example.test/api/v1/applications/app-123' => Http::response(
                ['message' => 'failure containing server-side-test-token'],
                502
            ),
        ]);
        $client = new CoolifyApiClient([
            'url' => 'https://coolify.example.test',
            'token' => 'server-side-test-token',
            'environment' => 'testing',
        ]);

        try {
            $client->getApplication('../admin');
            self::fail('Unsafe resource identifiers must be rejected before requests.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('UUID is invalid', $exception->getMessage());
        }

        try {
            $client->getApplication('app-123');
            self::fail('Provider failures must not be accepted as successful responses.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('HTTP 502', $exception->getMessage());
            self::assertStringNotContainsString('server-side-test-token', $exception->getMessage());
        }
    }

    public function test_pelican_application_read_omits_container_environment_secrets(): void
    {
        Http::fake([
            'pelican.example.test/api/application/servers/100' => Http::response([
                'object' => 'server',
                'attributes' => [
                    'id' => 100,
                    'uuid' => '00000000-0000-4000-8000-000000000400',
                    'identifier' => 'fixture',
                    'name' => 'Minecraft Server',
                    'status' => null,
                    'suspended' => false,
                    'limits' => ['memory' => 512, 'disk' => 2048, 'cpu' => 100],
                    'feature_limits' => ['databases' => 1, 'allocations' => 1, 'backups' => 2],
                    'container' => [
                        'environment' => ['SERVER_SECRET' => 'must-not-leak'],
                    ],
                    'created_at' => '2026-01-01T00:00:00+00:00',
                    'updated_at' => '2026-01-01T00:00:00+00:00',
                ],
            ]),
        ]);
        $client = new PelicanApplicationApiClient([
            'url' => 'https://pelican.example.test',
            'application_key' => 'server-side-test-key',
            'environment' => 'testing',
        ]);

        $server = $client->getServer(100);

        self::assertSame(100, $server['id']);
        self::assertSame('Minecraft Server', $server['name']);
        self::assertSame(512, $server['limits']['memory']);
        self::assertArrayNotHasKey('container', $server);
        self::assertArrayNotHasKey('SERVER_SECRET', $server);
        Http::assertSent(static fn (Request $request): bool => $request->url()
            === 'https://pelican.example.test/api/application/servers/100'
            && $request->hasHeader('Authorization', 'Bearer server-side-test-key'));
    }
}
