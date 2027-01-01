<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ProvisioningOperation;
use App\Models\ServiceMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProvisioningOperationController extends Controller
{
    public function index(): JsonResponse
    {
        return new JsonResponse([
            'data' => ProvisioningOperation::query()
                ->orderByDesc('id')
                ->paginate(50),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service_mapping_id' => ['required', 'integer', 'exists:service_mappings,id'],
            'operation' => ['required', 'string', 'in:provision,suspend,unsuspend,cancel,renew,reconcile'],
        ]);

        $service = ServiceMapping::query()->findOrFail($data['service_mapping_id']);
        $idempotencyKey = implode(':', [
            $service->provider,
            (string) $service->getKey(),
            $data['operation'],
            'v1',
        ]);

        $operation = DB::transaction(function () use (
            $request,
            $service,
            $data,
            $idempotencyKey
        ): ProvisioningOperation {
            $operation = ProvisioningOperation::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($operation !== null) {
                return $operation;
            }

            $operation = ProvisioningOperation::query()->create([
                'service_mapping_id' => $service->getKey(),
                'idempotency_key' => $idempotencyKey,
                'provider' => $service->provider,
                'operation' => $data['operation'],
                'status' => 'queued',
                'attempts' => 0,
                'next_attempt_at' => now(),
            ]);
            $this->audit($request, 'provisioning.requested', $operation, $service);
            return $operation;
        });

        return new JsonResponse([
            'data' => $operation,
            'status' => 'queued',
            'provider_execution' => 'disabled_until_credentials_and_policy_are_configured',
        ], 202);
    }

    public function reconcile(Request $request, int $operationId): JsonResponse
    {
        $operation = ProvisioningOperation::query()->findOrFail($operationId);
        $service = $operation->serviceMapping;
        $configuration = config('services.darkxnet.providers.'.$operation->provider, []);
        $enabled = (bool) ($configuration['enabled'] ?? false);

        if ($service === null || !$enabled) {
            $operation->forceFill([
                'status' => 'blocked',
                'error_code' => 'PROVIDER_CREDENTIALS_UNAVAILABLE',
                'completed_at' => null,
            ])->save();
            $this->audit($request, 'provisioning.blocked', $operation, $service);

            return new JsonResponse([
                'status' => 'blocked',
                'message' => 'Provider execution is not available.',
            ], 503);
        }

        $operation->forceFill([
            'status' => 'requires_implementation',
            'error_code' => 'SUPPORTED_WRITE_ADAPTER_PENDING',
            'attempts' => $operation->attempts + 1,
        ])->save();
        $this->audit($request, 'provisioning.blocked', $operation, $service);

        return new JsonResponse([
            'status' => 'blocked',
            'message' => 'The provider read adapter is configured, but this write action is not implemented.',
        ], 409);
    }

    private function audit(
        Request $request,
        string $event,
        ProvisioningOperation $operation,
        ?ServiceMapping $service
    ): void {
        AuditLog::query()->create([
            'actor_user_id' => $request->user()?->getKey(),
            'event' => $event,
            'subject_type' => ServiceMapping::class,
            'subject_id' => $service === null ? null : (string) $service->getKey(),
            'metadata' => [
                'operation_id' => $operation->getKey(),
                'operation' => $operation->operation,
                'provider' => $operation->provider,
            ],
            'ip_address' => $request->ip(),
        ]);
    }
}
