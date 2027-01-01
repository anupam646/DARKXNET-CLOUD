<?php

namespace App\Providers;

use App\Models\ServiceMapping;
use App\Models\User;
use App\Policies\ServiceMappingPolicy;
use App\Services\Coolify\CoolifyApiClient;
use App\Services\Pelican\PelicanApplicationApiClient;
use Darkxnet\Pnlcs\PnlcsApiClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PnlcsApiClient::class, static function (): PnlcsApiClient {
            $provider = config('services.darkxnet.providers.pnlcs', []);

            return new PnlcsApiClient([
                'PNLCS_API_URL' => (string) ($provider['url'] ?? ''),
                'PNLCS_API_IDENTIFIER' => (string) ($provider['identifier'] ?? ''),
                'PNLCS_API_SECRET' => (string) ($provider['secret'] ?? ''),
                'APP_ENV' => app()->environment(),
            ]);
        });
        $this->app->bind(CoolifyApiClient::class, static function (): CoolifyApiClient {
            $provider = config('services.darkxnet.providers.coolify', []);

            return new CoolifyApiClient([
                'url' => $provider['url'] ?? '',
                'token' => $provider['token'] ?? '',
                'environment' => app()->environment(),
            ]);
        });
        $this->app->bind(PelicanApplicationApiClient::class, static function (): PelicanApplicationApiClient {
            $provider = config('services.darkxnet.providers.pelican', []);

            return new PelicanApplicationApiClient([
                'url' => $provider['url'] ?? '',
                'application_key' => $provider['application_key'] ?? '',
                'environment' => app()->environment(),
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(static function (User $user, string $ability): ?bool {
            if ($user->hasRole('super_admin')) {
                return true;
            }

            return $user->hasPermission($ability) ? true : null;
        });
        Gate::policy(ServiceMapping::class, ServiceMappingPolicy::class);

        RateLimiter::for('login', static function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(6)->by($email.'|'.$request->ip());
        });
        RateLimiter::for('register', static fn (Request $request): Limit => Limit::perMinute(3)->by(
            (string) $request->ip()
        ));
        RateLimiter::for('catalog', static fn (Request $request): Limit => Limit::perMinute(30)->by(
            (string) $request->ip()
        ));
        RateLimiter::for('password-reset', static function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(3)->by($email.'|'.$request->ip());
        });
        RateLimiter::for('account', static fn (Request $request): Limit => Limit::perMinute(10)->by(
            (string) $request->user()?->getAuthIdentifier()
        ));
    }
}
