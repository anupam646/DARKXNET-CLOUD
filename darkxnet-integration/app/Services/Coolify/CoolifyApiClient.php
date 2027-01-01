<?php

namespace App\Services\Coolify;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CoolifyApiClient
{
    private readonly string $apiUrl;

    public function __construct(array $configuration)
    {
        $url = rtrim((string) ($configuration['url'] ?? ''), '/');
        $token = trim((string) ($configuration['token'] ?? ''));
        $environment = (string) ($configuration['environment'] ?? 'local');
        $parts = parse_url($url);

        if ($url === '' || $token === '' || $parts === false || empty($parts['host'])
            || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
            || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new RuntimeException('Coolify API origin and bearer token are required.');
        }
        if ($environment === 'production' && $parts['scheme'] !== 'https') {
            throw new RuntimeException('Coolify API origin must use HTTPS in production.');
        }

        $this->apiUrl = $url.'/api/v1';
        $this->token = $token;
    }

    private readonly string $token;

    /**
     * @return list<array{uuid: string, name: string, status: string, fqdn: ?string, created_at: ?string}>
     */
    public function listApplications(?string $tag = null): array
    {
        $parameters = $tag === null ? [] : ['tag' => $this->validateTag($tag)];
        $payload = $this->getJson('/applications', $parameters);
        if (!is_array($payload) || !array_is_list($payload)) {
            throw new RuntimeException('Coolify applications response has an invalid shape.');
        }

        return array_map(fn (array $application): array => $this->applicationSummary($application), $payload);
    }

    /**
     * @return array{uuid: string, name: string, status: string, fqdn: ?string, created_at: ?string}
     */
    public function getApplication(string $uuid): array
    {
        $payload = $this->getJson('/applications/'.$this->validateUuid($uuid));
        if (!is_array($payload) || array_is_list($payload)) {
            throw new RuntimeException('Coolify application response has an invalid shape.');
        }

        $application = $this->applicationSummary($payload);
        if ($application['uuid'] !== $uuid) {
            throw new RuntimeException('Coolify returned a different application UUID than requested.');
        }

        return $application;
    }

    /**
     * @return array{count: int, deployments: list<array{deployment_uuid: string, status: string, created_at: ?string}>}
     */
    public function listApplicationDeployments(string $uuid, int $skip = 0, int $take = 10): array
    {
        if ($skip < 0 || $take < 1 || $take > 100) {
            throw new RuntimeException('Coolify deployment pagination is outside the supported range.');
        }

        $payload = $this->getJson('/deployments/applications/'.$this->validateUuid($uuid), [
            'skip' => $skip,
            'take' => $take,
        ]);
        if (!is_array($payload) || !is_numeric($payload['count'] ?? null)
            || !is_array($payload['deployments'] ?? null) || !array_is_list($payload['deployments'])) {
            throw new RuntimeException('Coolify deployment list response has an invalid shape.');
        }

        $deployments = [];
        foreach ($payload['deployments'] as $deployment) {
            if (!is_array($deployment)
                || !is_string($deployment['deployment_uuid'] ?? null)
                || !is_string($deployment['status'] ?? null)) {
                throw new RuntimeException('Coolify deployment response is missing status fields.');
            }
            $deployments[] = [
                'deployment_uuid' => $deployment['deployment_uuid'],
                'status' => $deployment['status'],
                'created_at' => is_string($deployment['created_at'] ?? null) ? $deployment['created_at'] : null,
            ];
        }

        return ['count' => (int) $payload['count'], 'deployments' => $deployments];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->apiUrl)
            ->withToken($this->token)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false]);
    }

    /**
     * @param array<string, int|string> $parameters
     * @return array<mixed>
     */
    private function getJson(string $path, array $parameters = []): array
    {
        $response = $this->request()->get($path, $parameters);
        if (!$response->successful()) {
            throw new RuntimeException('Coolify API request failed with HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        if (!is_array($payload)) {
            throw new RuntimeException('Coolify API returned invalid JSON.');
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $application
     * @return array{uuid: string, name: string, status: string, fqdn: ?string, created_at: ?string}
     */
    private function applicationSummary(array $application): array
    {
        if (!is_string($application['uuid'] ?? null) || !is_string($application['name'] ?? null)
            || !is_string($application['status'] ?? null)) {
            throw new RuntimeException('Coolify application response is missing status fields.');
        }

        return [
            'uuid' => $application['uuid'],
            'name' => $application['name'],
            'status' => $application['status'],
            'fqdn' => is_string($application['fqdn'] ?? null) ? $application['fqdn'] : null,
            'created_at' => is_string($application['created_at'] ?? null) ? $application['created_at'] : null,
        ];
    }

    private function validateUuid(string $uuid): string
    {
        if (!preg_match('/^[A-Za-z0-9-]{1,128}$/', $uuid)) {
            throw new RuntimeException('Coolify resource UUID is invalid.');
        }

        return $uuid;
    }

    private function validateTag(string $tag): string
    {
        $tag = trim($tag);
        if ($tag === '' || strlen($tag) > 128) {
            throw new RuntimeException('Coolify application tag is invalid.');
        }

        return $tag;
    }
}
