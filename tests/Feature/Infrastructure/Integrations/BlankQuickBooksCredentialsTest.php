<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Integrations;

use App\Application\QuickBooks\OrderSync\Services\OrderSyncPreparationService;
use App\Application\QuickBooks\OrderSync\UseCases\ReportDryRunTotalsUseCase;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\QuickBooks\QuickBooksConfig;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class BlankQuickBooksCredentialsTest extends TestCase
{
    private const array BLANK_QUICKBOOKS_CONFIG = [
        'quickbooks.environment' => '',
        'quickbooks.client_id' => '',
        'quickbooks.client_secret' => '',
        'quickbooks.redirect_uri' => '',
        'quickbooks.realm_id' => '',
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->detectEnvironment(static fn(): string => 'local');
        \config(self::BLANK_QUICKBOOKS_CONFIG);
    }

    #[Test]
    public function the_quickbooks_config_refuses_blank_credentials(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->app->make(QuickBooksConfig::class);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function servicesWithoutAQuickBooksDependency(): iterable
    {
        yield 'dry-run totals report' => [ReportDryRunTotalsUseCase::class];
        yield 'order sync preparation' => [OrderSyncPreparationService::class];
    }

    /**
     * @param class-string $abstract
     */
    #[Test]
    #[DataProvider('servicesWithoutAQuickBooksDependency')]
    public function it_resolves_with_blank_quickbooks_credentials(string $abstract): void
    {
        self::assertInstanceOf($abstract, $this->app->make($abstract));
    }
}
