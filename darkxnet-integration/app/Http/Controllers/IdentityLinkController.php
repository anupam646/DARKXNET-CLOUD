<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomerProviderMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IdentityLinkController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:pnlcs,coolify,pelican'],
            'external_customer_id' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{1,191}$/'],
        ]);

        $mapping = DB::transaction(function () use ($request, $data): CustomerProviderMapping {
            $existing = CustomerProviderMapping::query()
                ->where('provider', $data['provider'])
                ->where('external_customer_id', $data['external_customer_id'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->user_id !== $request->user()->getKey()) {
                    abort(409, 'This provider account is already linked to another DARKXNET account.');
                }
                if ($existing->verified_at !== null) {
                    abort(409, 'This provider account is already linked and verified.');
                }
                return $existing;
            }

            $mapping = CustomerProviderMapping::query()->create([
                'user_id' => $request->user()->getKey(),
                'provider' => $data['provider'],
                'external_customer_id' => $data['external_customer_id'],
                'verification_method' => 'operator_confirmation_pending',
                'verified_at' => null,
            ]);

            $this->audit($request, 'identity_link.requested', $mapping);
            return $mapping;
        });

        return new JsonResponse([
            'data' => $mapping->only(['id', 'provider', 'external_customer_id', 'verification_method', 'verified_at']),
            'status' => 'pending_verification',
        ], 202);
    }

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse([
            'data' => $request->user()->customerProviderMappings()
                ->orderByDesc('id')
                ->get(['id', 'provider', 'external_customer_id', 'verification_method', 'verified_at']),
        ]);
    }

    public function destroy(Request $request, int $mappingId): JsonResponse
    {
        $mapping = $request->user()->customerProviderMappings()->findOrFail($mappingId);
        $mapping->delete();
        $this->audit($request, 'identity_link.revoked', $mapping);

        return new JsonResponse(['message' => 'Provider identity link revoked.']);
    }

    public function confirm(Request $request, int $mappingId): JsonResponse
    {
        $mapping = CustomerProviderMapping::query()->findOrFail($mappingId);
        $mapping->forceFill([
            'verification_method' => 'operator_confirmed',
            'verified_at' => now(),
        ])->save();
        $this->audit($request, 'identity_link.confirmed', $mapping);

        return new JsonResponse([
            'data' => $mapping->only(['id', 'provider', 'external_customer_id', 'verification_method', 'verified_at']),
            'status' => 'verified',
        ]);
    }

    private function audit(Request $request, string $event, CustomerProviderMapping $mapping): void
    {
        AuditLog::query()->create([
            'actor_user_id' => $request->user()?->getKey(),
            'event' => $event,
            'subject_type' => CustomerProviderMapping::class,
            'subject_id' => (string) $mapping->getKey(),
            'metadata' => [
                'provider' => $mapping->provider,
                'external_customer_id' => $mapping->external_customer_id,
            ],
            'ip_address' => $request->ip(),
        ]);
    }
}
