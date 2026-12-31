<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Application\HelpScout\Config\HelpScoutSystemUserId;
use App\Application\Mixpanel\UseCases\SyncOrdersToMixpanelUseCase;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Providers\HelpScoutServiceProvider;
use App\Providers\MixpanelServiceProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * @see HelpScoutServiceProvider
 * @see MixpanelServiceProvider
 */
#[CoversNothing]
final class ProviderConfigValuesTest extends TestCase
{
    #[Test]
    public function a_blank_mixpanel_analytics_salt_fails_naming_its_key(): void
    {
        \config()->set('mixpanel.analytics_salt', '');

        $this->assertResolvingNamesKey(SyncOrdersToMixpanelUseCase::class, 'mixpanel.analytics_salt');
    }

    #[Test]
    public function a_blank_helpscout_system_user_id_in_production_fails_naming_its_key(): void
    {
        $this->app->detectEnvironment(static fn(): string => 'production');
        \config()->set('helpscout.auth.appSecret', 'dummy-secret');
        \config()->set('helpscout.system_user_id', 0);

        $this->assertResolvingNamesKey(HelpScoutSystemUserId::class, 'helpscout.system_user_id');
    }

    /** @param class-string $service */
    private function assertResolvingNamesKey(string $service, string $configKey): void
    {
        try {
            $this->app->make($service);
            $this->fail('Expected an invalid configuration');
        } catch (InvalidConfigurationException $exception) {
            $this->assertSame($configKey, $exception->configKey);
        }
    }
}
