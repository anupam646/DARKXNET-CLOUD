<?php

declare(strict_types=1);

namespace Darkxnet\Pnlcs;

use Closure;
use RuntimeException;

final class PnlcsApiClient
{
    private readonly string $baseUrl;

    /**
     * The optional transport is injected only for deterministic tests.
     *
     * @param array<string, string> $configuration
     * @param null|Closure(string, string, array, string): array{status:int,body:string} $transport
     */
    public function __construct(array $configuration, private readonly ?Closure $transport = null)
    {
        $this->baseUrl = rtrim($configuration['PNLCS_API_URL'] ?? '', '/');
        if ($this->baseUrl === '' || trim($configuration['PNLCS_API_IDENTIFIER'] ?? '') === ''
            || trim($configuration['PNLCS_API_SECRET'] ?? '') === '') {
            throw new RuntimeException('PNLCS API URL and credentials are required.');
        }

        $parts = parse_url($this->baseUrl);
        if ($parts === false || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new RuntimeException('PNLCS_API_URL must be an HTTP(S) origin without a path, embedded credentials or query values.');
        }
        if (($configuration['APP_ENV'] ?? '') === 'production' && $parts['scheme'] !== 'https') {
            throw new RuntimeException('PNLCS_API_URL must use HTTPS in production.');
        }

        $this->identifier = $configuration['PNLCS_API_IDENTIFIER'];
        $this->secret = $configuration['PNLCS_API_SECRET'];
    }

    private readonly string $identifier;

    private readonly string $secret;

    /**
     * @param array<string, scalar|array|null> $parameters
     * @return array<string, mixed>
     */
    public function call(string $action, string $method, array $parameters = []): array
    {
        if (!preg_match('/^[a-z][a-z0-9]*$/', $action) || !in_array($method, ['GET', 'POST'], true)) {
            throw new RuntimeException('Unsupported PNLCS action or HTTP method.');
        }

        $url = $this->baseUrl.'/api/v1/'.$action;
        $body = '';
        if ($method === 'GET' && $parameters !== []) {
            $url .= '?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        } elseif ($method === 'POST') {
            $body = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = [
            'Accept: application/json',
            'X-API-Key: '.$this->identifier,
            'X-API-Secret: '.$this->secret,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $response = $this->transport !== null
            ? ($this->transport)($method, $url, $headers, $body)
            : CurlHttpTransport::send($method, $url, $headers, $body);

        if (!isset($response['status'], $response['body']) || !is_string($response['body'])) {
            throw new RuntimeException('PNLCS API transport returned an invalid response.');
        }
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException("PNLCS API action {$action} failed with HTTP {$response['status']}.");
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded) || ($decoded['result'] ?? null) !== 'success') {
            throw new RuntimeException("PNLCS API action {$action} returned an unsuccessful or invalid response.");
        }

        return $decoded;
    }
}
