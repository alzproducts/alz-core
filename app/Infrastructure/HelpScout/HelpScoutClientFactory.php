<?php

declare(strict_types=1);

namespace App\Infrastructure\HelpScout;

use App\Application\Contracts\HelpScout\AgentsClientInterface;
use App\Application\Contracts\HelpScout\ConnectivityClientInterface;
use App\Application\Contracts\HelpScout\ContactConversationLookupInterface;
use App\Application\Contracts\HelpScout\ConversationsClientInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\Contracts\HelpScout\MailboxesClientInterface;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\HelpScout\Clients\ConnectivityClient;
use App\Infrastructure\HelpScout\Clients\ConversationsClient;
use App\Infrastructure\HelpScout\Clients\ConversationWriteClient;
use App\Infrastructure\HelpScout\Clients\MailboxesClient;
use App\Infrastructure\HelpScout\Clients\UsersClient;
use App\Infrastructure\HelpScout\Mappers\CustomerMapper;
use App\Infrastructure\HelpScout\Services\NameFormatterService;
use App\Infrastructure\HelpScout\Services\PhoneFormatterService;
use App\Infrastructure\HelpScout\Support\NoRetryRestClientBuilder;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use HelpScout\Api\ApiClient;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Config;

final class HelpScoutClientFactory
{
    private static ?HelpScoutHttpTransport $transport = null;
    private static ?ApiClient $sdkClient = null;
    private static ?HelpScoutConfig $config = null;
    private static ?CustomerMapper $customerMapper = null;
    private static ?Closure $sdkTransport = null;

    public static function createConversationsClient(TransientLogThrottle $logThrottle): ConversationsClientInterface
    {
        return new ConversationsClient(self::getTransport($logThrottle));
    }

    public static function createContactConversationLookup(TransientLogThrottle $logThrottle): ContactConversationLookupInterface
    {
        return new ConversationsClient(self::getTransport($logThrottle));
    }

    public static function createConversationWriteClient(): ConversationWriteClientInterface
    {
        return new ConversationWriteClient(
            self::getSdkClient(),
            self::getConfig(),
            self::getCustomerMapper(),
        );
    }

    public static function createMailboxesClient(TransientLogThrottle $logThrottle): MailboxesClientInterface
    {
        return new MailboxesClient(self::getTransport($logThrottle));
    }

    public static function createUsersClient(TransientLogThrottle $logThrottle): AgentsClientInterface
    {
        return new UsersClient(self::getTransport($logThrottle));
    }

    public static function createConnectivityClient(TransientLogThrottle $logThrottle): ConnectivityClientInterface
    {
        return new ConnectivityClient(self::getTransport($logThrottle));
    }

    private static function getTransport(TransientLogThrottle $logThrottle): HelpScoutHttpTransport
    {
        return self::$transport ??= new HelpScoutHttpTransport(
            self::getConfig(),
            self::getSdkClient(),
            \app(HttpFactory::class),
            new HelpScoutErrorHandler($logThrottle),
        );
    }

    private static function getSdkClient(): ApiClient
    {
        return self::$sdkClient ??= self::createSdkClient();
    }

    private static function getConfig(): HelpScoutConfig
    {
        return self::$config ??= self::createConfig();
    }

    private static function getCustomerMapper(): CustomerMapper
    {
        return self::$customerMapper ??= new CustomerMapper(
            new NameFormatterService(),
            new PhoneFormatterService(),
        );
    }

    private static function createSdkClient(): ApiClient
    {
        /** @var array<string, mixed> $authConfig */
        $authConfig = \config('helpscout.auth', []);

        $builder = new NoRetryRestClientBuilder([
            'auth' => $authConfig,
            'guzzle' => ['timeout' => self::getConfig()->timeoutSeconds],
        ], self::$sdkTransport);

        return new ApiClient($builder->build());
    }

    private static function createConfig(): HelpScoutConfig
    {
        return new HelpScoutConfig(
            mailboxes: self::validateMailboxes(),
            timeoutSeconds: Config::integer('helpscout.timeout_seconds', 30),
            retryAttempts: Config::integer('helpscout.retry_attempts', 3),
        );
    }

    /**
     * @return array<string, int>
     *
     * @throws InvalidConfigurationException
     */
    private static function validateMailboxes(): array
    {
        $mailboxes = \config('helpscout.mailboxes');
        if (!\is_array($mailboxes) || ($mailboxes === [])) {
            throw new InvalidConfigurationException('helpscout.mailboxes');
        }

        /** @var array<string, int> $validated */
        $validated = [];
        foreach ($mailboxes as $name => $id) {
            if (!\is_string($name) || !\is_int($id)) {
                throw new InvalidConfigurationException(
                    'helpscout.mailboxes',
                    \sprintf('Invalid mailbox config: expected string => int, got %s => %s', \gettype($name), \gettype($id)),
                );
            }
            $validated[$name] = $id;
        }

        return $validated;
    }

    /**
     * @internal
     */
    public static function reset(): void
    {
        self::$transport = null;
        self::$sdkClient = null;
        self::$config = null;
        self::$customerMapper = null;
        self::$sdkTransport = null;
    }

    /**
     * @internal
     */
    public static function useSdkTransport(Closure $transport): void
    {
        self::reset();
        self::$sdkTransport = $transport;
    }
}
