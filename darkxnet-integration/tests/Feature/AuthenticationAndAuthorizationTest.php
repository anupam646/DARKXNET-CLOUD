<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ServiceMapping;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Closure;

class AuthenticationAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_registration_creates_a_customer_and_sends_verification(): void
    {
        Notification::fake();

        $response = $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->postJson(
            '/api/auth/register',
            [
                'name' => 'New Customer',
                'email' => 'New.Customer@example.test',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ]
        ));

        $response->assertCreated()
            ->assertJsonPath('user.email', 'new.customer@example.test')
            ->assertJsonPath('user.email_verified', false);
        $user = User::query()->where('email', 'new.customer@example.test')->firstOrFail();
        self::assertTrue($user->hasRole('customer'));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.registered',
            'actor_user_id' => $user->id,
        ]);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_login_rejects_bad_credentials_and_accepts_valid_credentials(): void
    {
        $user = User::factory()->create(['email' => 'login@example.test']);

        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'incorrect',
        ]))->assertUnprocessable()
            ->assertJsonPath('message', 'The supplied credentials are invalid.');

        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->postJson('/api/auth/login', [
            'email' => strtoupper($user->email),
            'password' => 'password',
        ]))->assertOk()
            ->assertJsonPath('user.id', $user->id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login_failed',
            'actor_user_id' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login_succeeded',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_logout_invalidates_the_authenticated_session_and_records_audit(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->postJson('/api/auth/logout'))
            ->assertOk()
            ->assertJsonPath('message', 'Signed out.');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logout',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_customers_can_only_view_their_own_services(): void
    {
        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();
        $customer = User::factory()->create();
        $customer->roles()->attach($customerRole);
        $otherCustomer = User::factory()->create();
        $otherCustomer->roles()->attach($customerRole);

        $ownService = ServiceMapping::query()->create([
            'user_id' => $customer->id,
            'billing_service_id' => 'pnlcs-own',
            'provider' => 'pelican',
            'provider_resource_id' => 'server-own',
            'status' => 'active',
        ]);
        $otherService = ServiceMapping::query()->create([
            'user_id' => $otherCustomer->id,
            'billing_service_id' => 'pnlcs-other',
            'provider' => 'coolify',
            'provider_resource_id' => 'app-other',
            'status' => 'active',
        ]);

        self::assertTrue($customer->can('view', $ownService));
        self::assertFalse($customer->can('view', $otherService));
        self::assertFalse($customer->hasPermission('services.view'));

        $this->actingAs($customer);
        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->getJson(
            '/api/services/'.$ownService->id
        ))->assertOk()
            ->assertJsonPath('data.id', $ownService->id);
        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->getJson(
            '/api/services/'.$otherService->id
        ))->assertNotFound();
    }

    public function test_technical_operator_can_view_services_but_not_manage_customer_roles(): void
    {
        $operator = User::factory()->create();
        $operatorRole = Role::query()->where('name', 'technical_operator')->firstOrFail();
        $operator->roles()->attach($operatorRole);
        $service = ServiceMapping::query()->create([
            'user_id' => User::factory()->create()->id,
            'billing_service_id' => 'pnlcs-server-1',
            'provider' => 'pelican',
            'provider_resource_id' => 'server-1',
            'status' => 'active',
        ]);

        self::assertTrue($operator->can('view', $service));
        self::assertTrue($operator->can('services.manage'));
        self::assertFalse($operator->can('customers.manage'));
    }

    public function test_password_reset_request_does_not_disclose_unknown_accounts(): void
    {
        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->postJson(
            '/api/auth/password/forgot',
            [
            'email' => 'not-registered@example.test',
            ]
        ))->assertAccepted()
            ->assertJsonPath(
                'message',
                'If the address is registered, password reset instructions have been sent.'
            );
    }

    public function test_valid_password_reset_changes_the_password_and_records_audit(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.test']);
        $token = Password::createToken($user);

        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->postJson(
            '/api/auth/password/reset',
            [
                'token' => $token,
                'email' => $user->email,
                'password' => 'NewStrongPass123!',
                'password_confirmation' => 'NewStrongPass123!',
            ]
        ))->assertOk();

        self::assertTrue(Hash::check('NewStrongPass123!', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.password_reset',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_changing_email_requires_verification_even_for_an_unverified_account(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'old-address@example.test']);
        $this->actingAs($user);

        $this->withoutPhp86FrameworkDeprecations(fn (): TestResponse => $this->patchJson(
            '/api/auth/profile',
            ['email' => 'new-address@example.test']
        ))->assertOk()
            ->assertJsonPath('user.email', 'new-address@example.test')
            ->assertJsonPath('user.email_verified', false);

        self::assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.profile_updated',
            'actor_user_id' => $user->id,
        ]);
    }

    private function withoutPhp86FrameworkDeprecations(Closure $request): TestResponse
    {
        $previousHandler = null;
        // Laravel 12 turns PHP 8.6's session-interface deprecation into a failed request.
        $previousHandler = set_error_handler(
            static function (int $severity, string $message, string $file, int $line) use (&$previousHandler): bool {
                if (str_starts_with(
                        $message,
                        'Class Illuminate\\Session\\ArraySessionHandler implementing SessionHandlerInterface'
                    )) {
                    return true;
                }

                if (is_callable($previousHandler)) {
                    return (bool) $previousHandler($severity, $message, $file, $line);
                }

                return false;
            }
        );

        try {
            return $request();
        } finally {
            restore_error_handler();
        }
    }
}
