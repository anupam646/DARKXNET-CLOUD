<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomerProviderMapping;
use App\Models\ProvisioningOperation;
use App\Models\Role;
use App\Models\ServiceMapping;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class IdentityAndMappingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_seed_is_repeatable_and_never_creates_an_admin_account(): void
    {
        $this->seed();
        $this->seed();

        $superAdmin = Role::with('permissions')->where('name', 'super_admin')->firstOrFail();
        $customer = Role::with('permissions')->where('name', 'customer')->firstOrFail();

        self::assertTrue($superAdmin->permissions->contains('name', 'settings.manage'));
        self::assertFalse($customer->permissions->contains('name', 'settings.manage'));
        self::assertDatabaseCount('roles', 6);
        self::assertDatabaseCount('users', 0);

        $user = User::factory()->create();
        $user->roles()->attach($customer);
        self::assertTrue($user->hasRole('customer'));
        self::assertTrue($user->hasPermission('services.own.view'));
        self::assertFalse($user->hasPermission('services.view'));
        self::assertFalse($user->hasPermission('nodes.manage'));

        $superUser = User::factory()->create();
        $superUser->roles()->attach($superAdmin);
        self::assertTrue($superUser->can('unlisted.permission'));
    }

    public function test_provider_and_service_mappings_are_persisted_with_tenant_ownership(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $customerMapping = CustomerProviderMapping::create([
            'user_id' => $user->id,
            'provider' => 'pnlcs',
            'external_customer_id' => 'client-1001',
            'verification_method' => 'operator_verified',
            'verified_at' => now(),
        ]);
        $service = ServiceMapping::create([
            'user_id' => $user->id,
            'billing_provider' => 'pnlcs',
            'billing_service_id' => 'service-2001',
            'provider' => 'pelican',
            'status' => 'pending',
            'metadata' => ['plan_key' => 'minecraft-basic'],
        ]);
        $operation = ProvisioningOperation::create([
            'service_mapping_id' => $service->id,
            'idempotency_key' => 'provision:service-2001:v1',
            'provider' => 'pelican',
            'operation' => 'provision',
        ]);

        self::assertSame($user->id, $customerMapping->user->id);
        self::assertSame($user->id, $service->user->id);
        self::assertSame('minecraft-basic', $service->refresh()->metadata['plan_key']);
        self::assertSame($service->id, $operation->serviceMapping->id);
        self::assertSame(0, $operation->refresh()->attempts);
        self::assertCount(1, $user->serviceMappings);
        self::assertCount(0, $otherUser->serviceMappings);
    }

    public function test_provider_customer_and_webhook_event_identifiers_are_unique(): void
    {
        $webhookColumns = Schema::getColumnListing('webhook_deliveries');
        self::assertContains('payload_sha256', $webhookColumns);
        self::assertNotContains('payload', $webhookColumns);
        self::assertNotContains('secret', $webhookColumns);

        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        CustomerProviderMapping::create([
            'user_id' => $firstUser->id,
            'provider' => 'pnlcs',
            'external_customer_id' => 'client-unique',
            'verification_method' => 'operator_verified',
        ]);

        try {
            CustomerProviderMapping::create([
                'user_id' => $secondUser->id,
                'provider' => 'pnlcs',
                'external_customer_id' => 'client-unique',
                'verification_method' => 'operator_verified',
            ]);
            self::fail('A PNLCS customer must not be linked to two DARKXNET accounts.');
        } catch (QueryException) {
            self::assertDatabaseCount('customer_provider_mappings', 1);
        }

        WebhookDelivery::create([
            'provider' => 'pnlcs',
            'event_id' => 'notification-100',
            'payload_sha256' => hash('sha256', 'mocked body'),
            'verification_method' => 'shared_secret',
            'received_at' => now(),
        ]);
        $this->expectException(QueryException::class);
        WebhookDelivery::create([
            'provider' => 'pnlcs',
            'event_id' => 'notification-100',
            'payload_sha256' => hash('sha256', 'replay body'),
            'verification_method' => 'shared_secret',
            'received_at' => now(),
        ]);
    }

    public function test_audit_entries_reject_model_updates_and_deletes(): void
    {
        $entry = AuditLog::create([
            'event' => 'provisioning.requested',
            'subject_type' => 'service',
            'subject_id' => 'service-1',
            'metadata' => ['source' => 'test'],
        ]);

        try {
            $entry->event = 'changed';
            $entry->save();
            self::fail('Audit entries must be append-only.');
        } catch (LogicException $exception) {
            self::assertSame('Audit log entries are append-only.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }
}
