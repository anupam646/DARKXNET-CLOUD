<?php

declare(strict_types=1);

namespace Darkxnet\Pnlcs;

use RuntimeException;

final class PnlcsBillingApi
{
    public function __construct(private readonly PnlcsApiClient $client) {}

    /**
     * Read the documented product endpoint and exclude hidden or retired
     * products using fields returned by PNLCS.
     *
     * @return list<array<string, mixed>>
     */
    public function listVisibleProducts(?int $productId = null, ?int $groupId = null, ?string $module = null): array
    {
        $parameters = [];
        if ($productId !== null) {
            $parameters['pid'] = $this->positiveId($productId, 'product');
        }
        if ($groupId !== null) {
            $parameters['gid'] = $this->positiveId($groupId, 'product group');
        }
        if ($module !== null) {
            $module = trim($module);
            if ($module === '' || strlen($module) > 64) {
                throw new RuntimeException('PNLCS product module filter is invalid.');
            }
            $parameters['module'] = $module;
        }

        $response = $this->client->call('getproducts', 'GET', $parameters);
        $products = $response['products'] ?? null;
        if (!is_array($products) || !array_is_list($products)) {
            throw new RuntimeException('PNLCS product response has an invalid shape.');
        }

        foreach ($products as $product) {
            if (!is_array($product) || !array_key_exists('hidden', $product)
                || !array_key_exists('retired', $product)
                || !is_bool($product['hidden']) || !is_bool($product['retired'])) {
                throw new RuntimeException('PNLCS product response is missing visibility fields.');
            }
        }

        return array_values(array_filter(
            $products,
            static fn (array $product): bool => !$product['hidden'] && !$product['retired']
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCurrencies(): array
    {
        $response = $this->client->call('getcurrencies', 'GET');
        $currencies = $response['currencies'] ?? null;
        if (!is_array($currencies) || !array_is_list($currencies)) {
            throw new RuntimeException('PNLCS currency response has an invalid shape.');
        }

        foreach ($currencies as $currency) {
            if (!is_array($currency) || !is_numeric($currency['id'] ?? null)
                || !is_string($currency['code'] ?? null)
                || !is_bool($currency['is_default'] ?? null)) {
                throw new RuntimeException('PNLCS currency response is missing catalogue fields.');
            }
        }

        return $currencies;
    }

    /**
     * @return array{totalresults: int, startnumber: int, numreturned: int, data: list<array<string, mixed>>}
     */
    public function listCustomerServices(int $clientId, int $offset = 0, int $limit = 25): array
    {
        $clientId = $this->positiveId($clientId, 'client');

        return $this->customerPaginated('getclientsproducts', $clientId, [
            'clientid' => $clientId,
            'limitstart' => $this->offset($offset),
            'limitnum' => $this->limit($limit),
        ]);
    }

    /**
     * @return array{totalresults: int, startnumber: int, numreturned: int, data: list<array<string, mixed>>}
     */
    public function listCustomerInvoices(int $clientId, int $offset = 0, int $limit = 25): array
    {
        $clientId = $this->positiveId($clientId, 'client');

        return $this->customerPaginated('getinvoices', $clientId, [
            'userid' => $clientId,
            'limitstart' => $this->offset($offset),
            'limitnum' => $this->limit($limit),
        ]);
    }

    /**
     * @return array{totalresults: int, startnumber: int, numreturned: int, data: list<array<string, mixed>>}
     */
    public function listCustomerOrders(int $clientId, int $offset = 0, int $limit = 25): array
    {
        $clientId = $this->positiveId($clientId, 'client');

        return $this->customerPaginated('getorders', $clientId, [
            'userid' => $clientId,
            'limitstart' => $this->offset($offset),
            'limitnum' => $this->limit($limit),
        ]);
    }

    /**
     * Return an invoice only when its canonical client_id matches the mapped
     * PNLCS client. Do not send the raw invoice array to the browser.
     *
     * @return array<string, mixed>
     */
    public function getInvoiceForCustomer(int $clientId, int $invoiceId): array
    {
        $clientId = $this->positiveId($clientId, 'client');
        $response = $this->client->call('getinvoice', 'GET', [
            'invoiceid' => $this->positiveId($invoiceId, 'invoice'),
        ]);
        $invoice = $response['invoice'] ?? null;
        if (!is_array($invoice) || !isset($invoice['client_id']) || !is_numeric($invoice['client_id'])) {
            throw new RuntimeException('PNLCS invoice response has an invalid shape.');
        }
        if ((int) $invoice['client_id'] !== $clientId) {
            throw new RuntimeException('PNLCS invoice does not belong to the mapped client.');
        }

        return $invoice;
    }

    /**
     * @param array<string, int> $parameters
     * @return array{totalresults: int, startnumber: int, numreturned: int, data: list<array<string, mixed>>}
     */
    private function customerPaginated(string $action, int $clientId, array $parameters): array
    {
        $page = $this->paginated($action, $parameters);
        foreach ($page['data'] as $row) {
            if (!isset($row['client_id']) || !is_numeric($row['client_id'])
                || (int) $row['client_id'] !== $clientId) {
                throw new RuntimeException("PNLCS {$action} returned a record outside the mapped client.");
            }
        }

        return $page;
    }

    /**
     * @param array<string, int> $parameters
     * @return array{totalresults: int, startnumber: int, numreturned: int, data: list<array<string, mixed>>}
     */
    private function paginated(string $action, array $parameters): array
    {
        $response = $this->client->call($action, 'GET', $parameters);
        $data = $response['data'] ?? null;
        $total = $response['totalresults'] ?? null;
        $start = $response['startnumber'] ?? null;
        $returned = $response['numreturned'] ?? null;
        if (!is_array($data) || !array_is_list($data)
            || !is_numeric($total) || !is_numeric($start) || !is_numeric($returned)) {
            throw new RuntimeException("PNLCS {$action} response has an invalid pagination shape.");
        }
        foreach ($data as $row) {
            if (!is_array($row)) {
                throw new RuntimeException("PNLCS {$action} response contains an invalid record.");
            }
        }

        return [
            'totalresults' => (int) $total,
            'startnumber' => (int) $start,
            'numreturned' => (int) $returned,
            'data' => $data,
        ];
    }

    private function positiveId(int $id, string $label): int
    {
        if ($id < 1) {
            throw new RuntimeException("PNLCS {$label} ID must be positive.");
        }

        return $id;
    }

    private function offset(int $offset): int
    {
        if ($offset < 0) {
            throw new RuntimeException('PNLCS pagination offset cannot be negative.');
        }

        return $offset;
    }

    private function limit(int $limit): int
    {
        if ($limit < 1 || $limit > 250) {
            throw new RuntimeException('PNLCS page size must be between 1 and 250.');
        }

        return $limit;
    }
}
