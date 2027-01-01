<?php

declare(strict_types=1);

namespace Darkxnet\Pnlcs;

use RuntimeException;

final class RazorpaySynchronizer
{
    public function __construct(private readonly PnlcsApiClient $client)
    {
    }

    /**
     * @param array<string, string> $configuration
     * @return list<string>
     */
    public function sync(array $configuration): array
    {
        foreach (['RAZORPAY_KEY_ID', 'RAZORPAY_KEY_SECRET', 'RAZORPAY_WEBHOOK_SECRET'] as $key) {
            if (trim($configuration[$key] ?? '') === '') {
                throw new RuntimeException("{$key} must be configured before synchronizing Razorpay.");
            }
        }

        $schema = $this->client->call('getmoduleconfigurationparameters', 'GET', [
            'moduleType' => 'gateway',
            'moduleName' => 'razorpay',
        ]);
        $available = array_map(
            static fn (array $parameter): string => (string) ($parameter['name'] ?? ''),
            is_array($schema['parameters'] ?? null) ? $schema['parameters'] : []
        );
        foreach (['key_id', 'key_secret', 'webhook_secret', 'test_mode'] as $requiredField) {
            if (!in_array($requiredField, $available, true)) {
                throw new RuntimeException('Installed PNLCS Razorpay module does not expose the expected configuration schema.');
            }
        }

        $updated = $this->client->call('updatemoduleconfiguration', 'POST', [
            'moduleType' => 'gateway',
            'moduleName' => 'razorpay',
            'parameters' => [
                'key_id' => $configuration['RAZORPAY_KEY_ID'],
                'key_secret' => $configuration['RAZORPAY_KEY_SECRET'],
                'webhook_secret' => $configuration['RAZORPAY_WEBHOOK_SECRET'],
                'test_mode' => in_array(strtolower($configuration['RAZORPAY_TEST_MODE'] ?? 'true'), ['true', '1'], true)
                    ? '1'
                    : '0',
            ],
        ]);
        $names = $updated['updated'] ?? null;
        if (!is_array($names) || !in_array('key_id', $names, true)
            || !in_array('key_secret', $names, true) || !in_array('webhook_secret', $names, true)
            || !in_array('test_mode', $names, true)) {
            throw new RuntimeException('PNLCS did not confirm the expected Razorpay settings were updated.');
        }

        return array_values(array_filter($names, 'is_string'));
    }
}
