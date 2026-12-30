<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\ErrorReporterInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\ErrorReporting\SentryErrorReporter;
use App\Infrastructure\Integrations\IntegrationCredentials;
use App\Infrastructure\Sentry\SentryBeforeBreadcrumbCallback;
use App\Infrastructure\Sentry\SentryBeforeSendCallback;
use App\Infrastructure\Sentry\SentryBeforeSendTransactionCallback;
use App\Infrastructure\Support\RunningJob;
use Illuminate\Support\ServiceProvider;
use Override;
use Sentry\SentrySdk;

final class AppServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->singleton(ErrorReporterInterface::class, SentryErrorReporter::class);
        // intentional: never scoped(), as the singleton ShopwiredClientFactory keeps its limiter, which holds this object, across jobs.
        $this->app->singleton(RunningJob::class);

        // Set Sentry's hook callbacks before Sentry initializes
        // (must be in register(), not boot(), to run before Sentry's ServiceProvider)
        $this->app->booting(static function (): void {
            if (\class_exists(SentrySdk::class)) {
                \config([
                    'sentry.before_breadcrumb' => new SentryBeforeBreadcrumbCallback(),
                    'sentry.before_send' => new SentryBeforeSendCallback(),
                    'sentry.before_send_transaction' => new SentryBeforeSendTransactionCallback(),
                ]);
            }
        });
    }

    public function boot(): void
    {
        // intentional: before the CI skip and in every environment — staging and CI must refuse too.
        $this->refuseMfaSwitchOutsideLocal();

        $isCi = (\getenv('CI') !== false) || (\getenv('GITHUB_ACTIONS') !== false);

        if ($this->app->environment('production') && ! $isCi) {
            self::validateProductionEnvironment();
        }
    }

    /** @var array<string, string> */
    private const array REQUIRED_PRODUCTION_CONFIGS = [
        'app.key' => 'Application encryption key (APP_KEY)',
        'call-tracking.default_business_phone_number' => 'Default business phone number (DEFAULT_BUSINESS_PHONE_NUMBER)',
        'database.connections.pgsql.host' => 'Database host (DB_HOST)',
        'database.connections.pgsql.password' => 'Database password (DB_PASSWORD)',
        'database.redis.default.host' => 'Redis host (REDIS_HOST)',
        'database.redis.default.password' => 'Redis password (REDIS_PASSWORD)',
        'horizon.auth.username' => 'Horizon dashboard username (HORIZON_USER)',
        'horizon.auth.password' => 'Horizon dashboard password (HORIZON_PASSWORD)',
        'services.supabase.url' => 'Supabase project URL (SUPABASE_URL)',
        'sentry.dsn' => 'Sentry DSN (SENTRY_LARAVEL_DSN)',
        ...IntegrationCredentials::ALL,
    ];

    private function refuseMfaSwitchOutsideLocal(): void
    {
        if (\config()->boolean('services.supabase.require_mfa') || $this->app->environment('local', 'testing')) {
            return;
        }

        throw new InvalidConfigurationException(
            'services.supabase.require_mfa',
            'SECURITY: SUPABASE_REQUIRE_MFA=false accepts password-only tokens and is refused outside the local and testing environments. Unset it or set it to true.',
        );
    }

    private static function validateProductionEnvironment(): void
    {
        self::ensureRequiredConfigsPresent();
        self::validateAppKeyFormat();
    }

    private static function ensureRequiredConfigsPresent(): void
    {
        $missing = [];

        foreach (self::REQUIRED_PRODUCTION_CONFIGS as $configKey => $description) {
            $value = \config($configKey);

            if (($value === null) || ($value === '') || ($value === false)) {
                $missing[] = $description;
            }
        }

        if ($missing !== []) {
            $list = \implode("\n  - ", $missing);

            throw new InvalidConfigurationException(
                'production.required',
                "SECURITY: Production deployment blocked. The following required configuration values are not set:\n\n  - {$list}\n\nApplication cannot start safely. Please configure these variables in your deployment environment.",
            );
        }
    }

    private static function validateAppKeyFormat(): void
    {
        $appKey = \config('app.key');

        if (! \is_string($appKey) || (\mb_strlen($appKey) < 32)) {
            throw new InvalidConfigurationException(
                'app.key',
                "SECURITY: APP_KEY is too short or invalid. Run 'php artisan key:generate' to create a secure key.",
            );
        }
    }
}
