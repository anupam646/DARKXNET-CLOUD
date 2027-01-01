<?php

namespace Tests\Feature;

use Darkxnet\Pnlcs\PnlcsApiClient;
use Darkxnet\Pnlcs\PnlcsBillingApi;
use Tests\TestCase;

class PnlcsCatalogTest extends TestCase
{
    public function test_catalog_is_explicitly_unavailable_when_pnlcs_is_disabled(): void
    {
        config(['services.darkxnet.providers.pnlcs.enabled' => false]);

        $this->getJson('/api/catalog')
            ->assertServiceUnavailable()
            ->assertJsonPath('status', 'unavailable');
    }

    public function test_catalog_uses_mocked_pnlcs_reads_and_exposes_only_public_fields(): void
    {
        config([
            'services.darkxnet.providers.pnlcs.enabled' => true,
            'services.darkxnet.providers.pnlcs.url' => 'https://billing.example.test',
            'services.darkxnet.providers.pnlcs.identifier' => 'test-identifier',
            'services.darkxnet.providers.pnlcs.secret' => 'test-secret',
        ]);
        $calls = [];
        $responses = [
            [
                'status' => 200,
                'body' => json_encode([
                    'result' => 'success',
                    'products' => [[
                        'id' => 12,
                        'name' => 'Web Starter',
                        'description' => '<b>Managed websites</b>',
                        'hidden' => false,
                        'retired' => false,
                        'group' => ['name' => 'Web Hosting'],
                        'pricing' => [[
                            'currency_id' => 1,
                            'monthly' => '12.00',
                            'quarterly' => '-1.00',
                        ]],
                        'server_type' => 'internal-module-name',
                        'config_options' => ['credentials' => 'must-not-leak'],
                    ]],
                ], JSON_THROW_ON_ERROR),
            ],
            [
                'status' => 200,
                'body' => json_encode([
                    'result' => 'success',
                    'currencies' => [[
                        'id' => 1,
                        'code' => 'USD',
                        'prefix' => '$',
                        'suffix' => '',
                        'is_default' => true,
                        'rate' => '1.00000',
                    ]],
                ], JSON_THROW_ON_ERROR),
            ],
        ];
        $client = new PnlcsApiClient([
            'PNLCS_API_URL' => 'https://billing.example.test',
            'PNLCS_API_IDENTIFIER' => 'test-identifier',
            'PNLCS_API_SECRET' => 'test-secret',
            'APP_ENV' => 'testing',
        ], static function (string $method, string $url, array $headers, string $body) use (&$calls, &$responses): array {
            $calls[] = compact('method', 'url', 'headers', 'body');

            return array_shift($responses);
        });
        $this->app->instance(PnlcsBillingApi::class, new PnlcsBillingApi($client));

        $response = $this->getJson('/api/catalog');
        $response->assertOk()
            ->assertJsonPath('data.0.name', 'Web Starter')
            ->assertJsonPath('data.0.description', 'Managed websites')
            ->assertJsonPath('data.0.group', 'Web Hosting')
            ->assertJsonPath('data.0.pricing.0.monthly', '12.00')
            ->assertJsonPath('data.0.pricing.0.quarterly', null)
            ->assertJsonPath('currencies.0.code', 'USD')
            ->assertJsonMissingPath('currencies.0.rate')
            ->assertJsonMissingPath('data.0.server_type')
            ->assertJsonMissingPath('data.0.config_options');
        self::assertSame(2, count($calls));
        self::assertStringContainsString('/api/v1/getproducts', $calls[0]['url']);
        self::assertStringContainsString('/api/v1/getcurrencies', $calls[1]['url']);
    }
}
