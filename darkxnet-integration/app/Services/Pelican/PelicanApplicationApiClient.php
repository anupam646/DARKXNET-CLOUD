<?php

namespace App\Services\Pelican;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PelicanApplicationApiClient
{
    private readonly string $apiUrl;

    public function __construct(array $configuration)
    {
        $url = rtrim((string) ($configuration['url'] ?? ''), '/');
        $key = trim((string) ($configuration['application_key'] ?? ''));
        $environment = (string) ($configuration['environment'] ?? 'local');
        $parts = parse_url($url);

        if ($url === '' || $key === '' || $parts === false || empty($parts['host'])
            || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
            || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new RuntimeException('Pelican API origin and Application API key are required.');
        }
        if ($environment === 'production' && $parts['scheme'] !== 'https') {
            throw new RuntimeException('Pelican API origin must use HTTPS in production.');
        }

        $this->apiUrl = $url.'/api/application';
        $this->key = $key;
    }

    private readonly string $key;

    /**
     * The Application API response contains environment variables. This
     * method deliberately returns only the fields needed for status display.
     *
     * @return array{id: int, uuid: string, identifier: string, name: string, status: string|null, suspended: bool, limits: array<string, mixed>, feature_limits: array<string, mixed>, created_at: ?string, updated_at: ?string}
     */
    public function getServer(int $serverId): array
    {
        if ($serverId < 1) {
            throw new RuntimeException('Pelican server ID must be positive.');
        }

        $response = $this->request()->get('/servers/'.$serverId);
        if (!$response->successful()) {
            throw new RuntimeException('Pelican Application API request failed with HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        $attributes = is_array($payload) ? ($payload['attributes'] ?? null) : null;
        if (!is_array($attributes)
            || !is_numeric($attributes['id'] ?? null)
            || (int) $attributes['id'] !== $serverId
            || !is_string($attributes['uuid'] ?? null)
            || !is_string($attributes['identifier'] ?? null)
            || !is_string($attributes['name'] ?? null)
            || (!is_string($attributes['status'] ?? null) && ($attributes['status'] ?? null) !== null)
            || !is_bool($attributes['suspended'] ?? null)
            || !is_array($attributes['limits'] ?? null)
            || !is_array($attributes['feature_limits'] ?? null)) {
            throw new RuntimeException('Pelican Application API server response has an invalid shape.');
        }

        return [
            'id' => $serverId,
            'uuid' => $attributes['uuid'],
            'identifier' => $attributes['identifier'],
            'name' => $attributes['name'],
            'status' => $attributes['status'],
            'suspended' => $attributes['suspended'],
            'limits' => $attributes['limits'],
            'feature_limits' => $attributes['feature_limits'],
            'created_at' => is_string($attributes['created_at'] ?? null) ? $attributes['created_at'] : null,
            'updated_at' => is_string($attributes['updated_at'] ?? null) ? $attributes['updated_at'] : null,
        ];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->apiUrl)
            ->withToken($this->key)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false]);
    }
}
