<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Integrations;

use App\Application\Contracts\HelpScout\ConversationsClientInterface;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Application\Contracts\RemoteStorageInterface;
use App\Application\Contracts\ReviewsIoClientInterface;
use App\Application\Contracts\Shopwired\OrderClientInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class BlankCredentialsWithoutStandInTest extends TestCase
{
    private const array BLANK_VENDOR_CREDENTIALS = [
        'shopwired.api_key' => '',
        'shopwired.api_secret' => '',
        'linnworks.application_id' => '',
        'linnworks.application_secret' => '',
        'linnworks.installation_token' => '',
        'mixpanel.service_account_username' => '',
        'mixpanel.service_account_password' => '',
        'mixpanel.project_id' => '',
        'reviewsio.api_key' => '',
        'reviewsio.store_id' => '',
        'helpscout.auth.appSecret' => '',
        'helpscout.mailboxes' => ['support' => 1],
        'filesystems.remote' => 's3',
        'filesystems.disks.s3.key' => '',
        'filesystems.disks.s3.secret' => '',
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->detectEnvironment(static fn(): string => 'local');
        \config(self::BLANK_VENDOR_CREDENTIALS);
        Http::fake();
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function clientsWithoutAStandIn(): iterable
    {
        yield 'ShopWired' => [OrderClientInterface::class];
        yield 'Linnworks' => [InventoryClientInterface::class];
        yield 'Mixpanel' => [MixpanelClientInterface::class];
        yield 'Reviews.io' => [ReviewsIoClientInterface::class];
        yield 'HelpScout reads' => [ConversationsClientInterface::class];
        yield 'S3' => [RemoteStorageInterface::class];
    }

    /**
     * @param class-string $abstract
     */
    #[Test]
    #[DataProvider('clientsWithoutAStandIn')]
    public function resolving_the_client_throws_and_sends_nothing(string $abstract): void
    {
        try {
            $this->app->make($abstract);
            $this->fail("{$abstract} resolved with blank credentials.");
        } catch (InvalidConfigurationException) {
            Http::assertNothingSent();
        }
    }
}
