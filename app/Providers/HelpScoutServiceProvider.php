<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Contracts\EscalationsConfigRepositoryInterface;
use App\Application\Contracts\HelpScout\AgentsClientInterface;
use App\Application\Contracts\HelpScout\ConnectivityClientInterface;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationsClientInterface;
use App\Application\Contracts\HelpScout\MailboxesClientInterface;
use App\Application\HelpScout\Config\HelpScoutSystemUserId;
use App\Application\HelpScout\Services\CachingHelpScoutService;
use App\Application\HelpScout\UseCases\GetEscalationsUseCase;
use App\Application\Support\EmailAliasResolver;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\HelpScout\HelpScoutClientFactory;
use App\Infrastructure\HelpScout\StandIns\StandInContactConversationLookup;
use App\Infrastructure\Integrations\IntegrationCredentials;
use App\Infrastructure\Support\TransientLogThrottle;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;
use Psr\Log\LoggerInterface;

final class HelpScoutServiceProvider extends ServiceProvider implements DeferrableProvider
{
    private const int PLACEHOLDER_SYSTEM_USER_ID = 1;

    #[Override]
    public function register(): void
    {
        $this->app->singleton(HelpScoutClientFactory::class);
        $this->registerClients();
        $this->registerContactConversationLookup();
        $this->registerSystemUserId();
        $this->registerUseCases();
        $this->registerEmailAliasResolver();
    }

    private function registerClients(): void
    {
        $this->app->singleton(
            ConversationsClientInterface::class,
            static fn(Application $app): ConversationsClientInterface => $app->make(HelpScoutClientFactory::class)->createConversationsClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            MailboxesClientInterface::class,
            static fn(Application $app): MailboxesClientInterface => $app->make(HelpScoutClientFactory::class)->createMailboxesClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            AgentsClientInterface::class,
            static fn(Application $app): AgentsClientInterface => $app->make(HelpScoutClientFactory::class)->createUsersClient($app->make(TransientLogThrottle::class)),
        );
        $this->app->singleton(
            ConnectivityClientInterface::class,
            static fn(Application $app): ConnectivityClientInterface => $app->make(HelpScoutClientFactory::class)->createConnectivityClient($app->make(TransientLogThrottle::class)),
        );
    }

    private function registerContactConversationLookup(): void
    {
        $this->app->singleton(
            ContactConversationLookupInterface::class,
            static fn(Application $app): ContactConversationLookupInterface => IntegrationCredentials::areSet(IntegrationCredentials::HELPSCOUT)
                ? $app->make(HelpScoutClientFactory::class)->createContactConversationLookup($app->make(TransientLogThrottle::class))
                : $app->make(StandInContactConversationLookup::class),
        );
    }

    private function registerSystemUserId(): void
    {
        $this->app->singleton(
            HelpScoutSystemUserId::class,
            static fn(): HelpScoutSystemUserId => IntegrationCredentials::areSet(IntegrationCredentials::HELPSCOUT)
                ? self::configuredSystemUserId()
                : new HelpScoutSystemUserId(IntId::from(self::PLACEHOLDER_SYSTEM_USER_ID)),
        );
    }

    private static function configuredSystemUserId(): HelpScoutSystemUserId
    {
        $configValue = \config('helpscout.system_user_id');
        $userId = \is_numeric($configValue) ? (int) $configValue : 0;

        if ($userId <= 0) {
            throw new InvalidConfigurationException(
                'helpscout.system_user_id',
                'HELPSCOUT_SYSTEM_USER_ID not configured. Get ID from: Help Scout → Manage → Users → Click user → ID in URL',
            );
        }

        return new HelpScoutSystemUserId(IntId::from($userId));
    }

    private function registerUseCases(): void
    {
        $this->app->bind(
            GetEscalationsUseCase::class,
            static fn(Application $app): GetEscalationsUseCase => new GetEscalationsUseCase(
                $app->make(CachingHelpScoutService::class),
                $app->make(EscalationsConfigRepositoryInterface::class),
                Config::integer('helpscout.mailboxes.support'),
                Config::integer('helpscout.mailboxes.purchase_orders'),
                $app->make(LoggerInterface::class),
            ),
        );
    }

    private function registerEmailAliasResolver(): void
    {
        $this->app->when(CachingHelpScoutService::class)
            ->needs(EmailAliasResolver::class)
            ->give(static function (): EmailAliasResolver {
                /** @var array<string, string> $aliases */
                $aliases = Config::array('helpscout.email_aliases', []);

                return new EmailAliasResolver($aliases);
            });
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public function provides(): array
    {
        return [
            HelpScoutClientFactory::class,
            ConversationsClientInterface::class,
            ContactConversationLookupInterface::class,
            MailboxesClientInterface::class,
            AgentsClientInterface::class,
            ConnectivityClientInterface::class,
            HelpScoutSystemUserId::class,
            GetEscalationsUseCase::class,
        ];
    }
}
