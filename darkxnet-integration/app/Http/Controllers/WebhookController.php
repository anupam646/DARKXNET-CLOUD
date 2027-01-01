<?php

namespace App\Http\Controllers;

use App\Models\WebhookDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebhookController extends Controller
{
    public function razorpay(Request $request): JsonResponse
    {
        $secret = (string) config('services.darkxnet.razorpay.webhook_secret', '');
        if ($secret === '') {
            return new JsonResponse(['status' => 'unconfigured'], 503);
        }

        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $expected = hash_hmac('sha256', $rawBody, $secret);
        if ($signature === '' || !hash_equals($expected, $signature)) {
            return new JsonResponse(['message' => 'Invalid webhook signature.'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return new JsonResponse(['message' => 'Invalid JSON payload.'], 400);
        }

        $eventId = $this->razorpayEventId($payload);
        $delivery = $this->recordDelivery('razorpay', $eventId, $rawBody, 'hmac_sha256');
        if ($delivery === null) {
            return new JsonResponse(['status' => 'already_received']);
        }

        $delivery->forceFill([
            'processing_status' => 'verified_pending_reconciliation',
        ])->save();

        return new JsonResponse(['status' => 'received']);
    }

    public function pnlcs(Request $request): JsonResponse
    {
        $secret = (string) config('services.darkxnet.pnlcs_webhook_secret', '');
        if ($secret === '') {
            return new JsonResponse(['status' => 'unconfigured'], 503);
        }

        $provided = (string) $request->header('X-Webhook-Secret', '');
        if ($provided === '' || !hash_equals($secret, $provided)) {
            return new JsonResponse(['message' => 'Invalid webhook secret.'], 401);
        }

        $rawBody = $request->getContent();
        $payload = json_decode($rawBody, true);
        $eventId = is_array($payload)
            ? (is_string($payload['event'] ?? null) ? $payload['event'] : '')
                .':'.hash('sha256', $rawBody)
            : hash('sha256', $rawBody);

        $delivery = $this->recordDelivery('pnlcs', $eventId, $rawBody, 'shared_secret');
        if ($delivery === null) {
            return new JsonResponse(['status' => 'already_received']);
        }

        $delivery->forceFill([
            'processing_status' => 'verified_pending_canonical_reconciliation',
        ])->save();

        return new JsonResponse(['status' => 'received']);
    }

    private function razorpayEventId(array $payload): string
    {
        foreach ([
            $payload['payload']['payment']['entity']['id'] ?? null,
            $payload['payload']['invoice']['entity']['id'] ?? null,
            $payload['payload']['subscription']['entity']['id'] ?? null,
        ] as $id) {
            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        if (is_string($payload['event'] ?? null) && $payload['event'] !== '') {
            return $payload['event'].':'.hash('sha256', json_encode($payload));
        }

        throw new \RuntimeException('Razorpay payload has no deduplicatable event identifier.');
    }

    private function recordDelivery(
        string $provider,
        string $eventId,
        string $rawBody,
        string $verificationMethod
    ): ?WebhookDelivery {
        return DB::transaction(function () use (
            $provider,
            $eventId,
            $rawBody,
            $verificationMethod
        ): ?WebhookDelivery {
            $existing = WebhookDelivery::query()
                ->where('provider', $provider)
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                return null;
            }

            return WebhookDelivery::query()->create([
                'provider' => $provider,
                'event_id' => $eventId,
                'payload_sha256' => hash('sha256', $rawBody),
                'verification_method' => $verificationMethod,
                'verified_at' => now(),
                'processing_status' => 'received',
                'received_at' => now(),
            ]);
        });
    }
}
