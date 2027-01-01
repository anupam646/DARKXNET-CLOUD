<?php

namespace App\Http\Controllers;

use App\Models\ServiceMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ServiceMappingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ServiceMapping::class);
        $query = $request->user()->hasRole('customer')
            ? $request->user()->serviceMappings()
            : ServiceMapping::query();

        return new JsonResponse([
            'data' => $query->orderByDesc('id')
                ->get(['id', 'user_id', 'provider', 'provider_resource_id', 'status', 'created_at']),
        ]);
    }

    public function show(Request $request, int $serviceId): JsonResponse
    {
        $service = $request->user()->serviceMappings()->findOrFail($serviceId);
        Gate::authorize('view', $service);

        return new JsonResponse([
            'data' => $service->only([
                'id',
                'provider',
                'provider_resource_id',
                'status',
                'created_at',
                'updated_at',
            ]),
        ]);
    }

    public function adminIndex(): JsonResponse
    {
        Gate::authorize('viewAny', ServiceMapping::class);

        return new JsonResponse([
            'data' => ServiceMapping::query()
                ->orderByDesc('id')
                ->paginate(50, ['id', 'user_id', 'provider', 'provider_resource_id', 'status', 'created_at']),
        ]);
    }
}
