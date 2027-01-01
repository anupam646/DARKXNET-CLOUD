<?php

namespace App\Http\Controllers;

use Darkxnet\Pnlcs\PnlcsBillingApi;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class CatalogController extends Controller
{
    private const PRICE_FIELDS = [
        'monthly',
        'quarterly',
        'semiannually',
        'annually',
        'biennially',
        'triennially',
        'monthly_setup',
        'quarterly_setup',
        'semiannually_setup',
        'annually_setup',
        'biennially_setup',
        'triennially_setup',
    ];

    public function index(): JsonResponse
    {
        $provider = config('services.darkxnet.providers.pnlcs', []);
        if (!($provider['enabled'] ?? false)
            || trim((string) ($provider['url'] ?? '')) === ''
            || trim((string) ($provider['identifier'] ?? '')) === ''
            || trim((string) ($provider['secret'] ?? '')) === '') {
            return new JsonResponse([
                'status' => 'unavailable',
                'message' => 'The billing catalogue is not configured.',
            ], 503);
        }

        $products = app(PnlcsBillingApi::class)->listVisibleProducts();
        $currencies = app(PnlcsBillingApi::class)->listCurrencies();

        return new JsonResponse([
            'data' => array_map(fn (array $product): array => $this->publicProduct($product), $products),
            'currencies' => array_map(
                static fn (array $currency): array => [
                    'id' => (int) $currency['id'],
                    'code' => $currency['code'],
                    'prefix' => (string) ($currency['prefix'] ?? ''),
                    'suffix' => (string) ($currency['suffix'] ?? ''),
                    'is_default' => $currency['is_default'],
                ],
                $currencies
            ),
        ]);
    }

    /**
     * Expose only customer-facing catalogue fields; PNLCS product records also
     * contain provisioning and configuration data that must stay server-side.
     *
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    private function publicProduct(array $product): array
    {
        if (!isset($product['id'], $product['name']) || !is_numeric($product['id'])
            || !is_string($product['name']) || !is_array($product['pricing'] ?? null)) {
            throw new RuntimeException('PNLCS product response is missing catalogue fields.');
        }

        $group = $product['group'] ?? null;
        if ($group !== null && (!is_array($group) || !is_string($group['name'] ?? null))) {
            throw new RuntimeException('PNLCS product response has an invalid group shape.');
        }

        $pricing = [];
        foreach ($product['pricing'] as $row) {
            if (!is_array($row) || !is_numeric($row['currency_id'] ?? null)) {
                throw new RuntimeException('PNLCS product response has an invalid pricing row.');
            }

            $prices = ['currency_id' => (int) $row['currency_id']];
            foreach (self::PRICE_FIELDS as $field) {
                $value = $row[$field] ?? null;
                if ($value !== null && !is_numeric($value)) {
                    throw new RuntimeException('PNLCS product response has an invalid price.');
                }
                $prices[$field] = $value === null || (float) $value < 0
                    ? null
                    : (string) $value;
            }
            $pricing[] = $prices;
        }

        return [
            'id' => (int) $product['id'],
            'name' => $product['name'],
            'description' => strip_tags((string) ($product['description'] ?? '')),
            'group' => $group['name'] ?? null,
            'pricing' => $pricing,
        ];
    }
}
