<?php

namespace Tests\Feature;

use App\Models\CustomerProviderMapping;
use App\Models\ProvisioningOperation;
use App\Models\ServiceMapping;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WorkflowAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_link_requires_explicit_confirmation_and_is_tenant_safe(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $user->roles()->attach(\App\Models\Role::where('name', 'customer')->firstOrFail());

        $response = $this->actingAs($user)
            ->postJson('/api/account/identity-links', [
                'provider' => 'pnlcs',
                'external_customer_id' => 'PNLCS-100',
            ]);
        $response->assertAccepted()
            ->assertJsonPath('status', 'pending_verification');

        $mapping = CustomerProviderMapping::firstOrFail();
        self::assertNull($mapping->verified_at);

        $this->actingAs($other)
            ->postJson('/api/account/identity-links', [
                'provider' => 'pnlcs',
                'external_customer_id' => 'PNLCS-100',
            ])
            ->assertConflict();
    }

    public function test_razorpay_webhook_requires_hmac_and_deduplicates_delivery(): void
    {
        config()->set('services.darkxnet.razorpay.webhook_secret', 'sandbox-secret');
        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_unique_1']]],
        ], JSON_THROW_ON_ERROR);

        $invalid = $this->postJson('/api/webhooks/razorpay', json_decode($body, true, 512, JSON_THROW_ON_ERROR));
        $invalid->assertUnauthorized();

        $signature = hash_hmac('sha256', $body, 'sandbox-secret');
        $valid = $this->call(
            'POST',
            '/api/webhooks/razorpay',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature],
            $body
        );
        $valid->assertOk()->assertJsonPath('status', 'received');

        $duplicate = $this->call(
            'POST',
            '/api/webhooks/razorpay',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature],
            $body
        );
        $duplicate->assertOk()->assertJsonPath('status', 'already_received');

        $this->assertDatabaseCount('webhook_deliveries', 1);
    }

    public function test_pnlcs_webhook_requires_shared_secret_and_never_auto_activates(): void
    {
        config()->set('services.darkxnet.pnlcs_webhook_secret', 'pnlcs-secret');
        $body = json_encode(['event' => 'invoice_paid', 'invoiceid' => '501'], JSON_THROW_ON_ERROR);

        $invalid = $this->call('POST', '/api/webhooks/pnlcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SECRET' => 'wrong',
        ], $body);
        $invalid->assertUnauthorized();

        $valid = $this->call('POST', '/api/webhooks/pnlcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SECRET' => 'pnlcs-secret',
        ], $body);
        $valid->assertOk();

        $this->assertDatabaseHas('webhook_deliveries', [
            'provider' => 'pnlcs',
            'processing_status' => 'verified_pending_canonical_reconciliation',
        ]);
    }

    public function test_provisioning_operation_is_idempotent_and_fails_closed_without_adapter_writes(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->roles()->attach(\App\Models\Role::where('name', 'super_admin')->firstOrFail());
        $service = ServiceMapping::create([
            'user_id' => $user->id,
            'billing_provider' => 'pnlcs',
            'billing_service_id' => 'service-501',
            'provider' => 'pelican',
            'provider_resource_id' => null,
            'status' => 'pending',
        ]);

        $first = $this->actingAs($admin)
            ->postJson('/api/admin/provisioning', [
                'service_mapping_id' => $service->id,
                'operation' => 'provision',
            ]);
        $first->assertAccepted()
            ->assertJsonPath('provider_execution', 'disabled_until_credentials_and_policy_are_configured');

        $second = $this->actingAs($admin)
            ->postJson('/api/admin/provisioning', [
                'service_mapping_id' => $service->id,
                'operation' => 'provision',
            ]);
        $second->assertAccepted();

        $this->assertDatabaseCount('provisioning_operations', 1);

        $operation = ProvisioningOperation::firstOrFail();
        $this->actingAs($admin)
            ->postJson('/api/admin/provisioning/'.$operation->id.'/reconcile')
            ->assertStatus(503)
            ->assertJsonPath('status', 'blocked');

        $operation->refresh();
        self::assertSame('blocked', $operation->status);
        self::assertSame('PROVIDER_CREDENTIALS_UNAVAILABLE', $operation->error_code);
    }

    public function test_manual_totp_secret_setup_and_confirmation_records_recovery_codes(): void
    {
        $this->seed();
        $user = User::factory()->create(['password' => Hash::make('StrongPassword!123')]);
        $user->roles()->attach(\App\Models\Role::where('name', 'customer')->firstOrFail());

        $setup = $this->actingAs($user)
            ->postJson('/api/auth/two-factor/setup');
        $setup->assertOk()
            ->assertJsonStructure(['secret', 'otpauth_uri']);

        $secret = $setup->json('secret');
        $code = $this->currentTotp($secret);
        $confirm = $this->actingAs($user)
            ->postJson('/api/auth/two-factor/confirm', ['code' => $code]);
        $confirm->assertOk()
            ->assertJsonStructure(['message', 'recovery_codes']);
        self::assertCount(10, $confirm->json('recovery_codes'));

        $user->refresh();
        self::assertNotNull($user->two_factor_enabled_at);
        self::assertCount(10, $user->two_factor_recovery_codes);
    }

    private function currentTotp(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        for ($i = 0; $i < strlen($secret); $i++) {
            $position = strpos($alphabet, $secret[$i]);
            $bits .= str_pad(decbin($position === false ? 0 : $position), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $key .= chr(bindec($chunk));
            }
        }
        $counter = pack('N*', 0, intdiv(time(), 30));
        $digest = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($digest[strlen($digest) - 1]) & 0x0F;
        $binary = (
            ((ord($digest[$offset]) & 0x7F) << 24)
            | ((ord($digest[$offset + 1]) & 0xFF) << 16)
            | ((ord($digest[$offset + 2]) & 0xFF) << 8)
            | (ord($digest[$offset + 3]) & 0xFF)
        );

        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
