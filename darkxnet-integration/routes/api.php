<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ServiceMappingController;
use App\Http\Controllers\IdentityLinkController;
use App\Http\Controllers\ProvisioningOperationController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\JsonResponse;

Route::get('/health', function () {
    $providers = config('services.darkxnet.providers');

    return new JsonResponse([
        'service' => 'DARKXNET CLOUD integration API',
        'status' => 'ok',
        'providers' => array_map(
            static fn (array $provider): array => ['enabled' => $provider['enabled']],
            $providers
        ),
    ]);
});

Route::get('/catalog', [CatalogController::class, 'index'])->middleware('throttle:catalog');

Route::post('/webhooks/razorpay', [WebhookController::class, 'razorpay'])
    ->middleware('throttle:60,1');
Route::post('/webhooks/pnlcs', [WebhookController::class, 'pnlcs'])
    ->middleware('throttle:60,1');

Route::middleware(['web', 'auth', 'verified'])->group(function (): void {
    Route::get('/services', [ServiceMappingController::class, 'index']);
    Route::get('/services/{serviceId}', [ServiceMappingController::class, 'show'])
        ->whereNumber('serviceId');
    Route::get('/admin/services', [ServiceMappingController::class, 'adminIndex'])
        ->middleware('permission:services.view');
    Route::post('/admin/identity-links/{mappingId}/confirm', [IdentityLinkController::class, 'confirm'])
        ->whereNumber('mappingId')
        ->middleware('permission:customers.manage');
    Route::get('/admin/provisioning', [ProvisioningOperationController::class, 'index'])
        ->middleware('permission:provisioning.manage');
    Route::post('/admin/provisioning', [ProvisioningOperationController::class, 'store'])
        ->middleware('permission:provisioning.manage');
    Route::post('/admin/provisioning/{operationId}/reconcile', [ProvisioningOperationController::class, 'reconcile'])
        ->whereNumber('operationId')
        ->middleware('permission:provisioning.manage');
});
