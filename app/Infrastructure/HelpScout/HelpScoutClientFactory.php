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
use App\Infrastructure\Integrations\IntegrationCredentials;
use App\Infrastructure\Support\TransientLogThrottle;
use Closure;
use HelpScout\Api\ApiClient;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Config;

final class HelpScoutClientFactory
{
    private ?HelpScoutHttpTransport $transport = null;
    private ?ApiClient $sdkClient = null;
    private ?HelpScoutConfig $config = null;
    private ?CustomerMapper $customerMapper = null;

    public function __construct(
        private readonly ?Closure $sdkTransport = null,
    ) {}

    public function createConversationsClient(TransientLogThrottle $logThrottle): ConversationsClientInterface
    {
        return new ConversationsClient($this->getTransport($logThrottle));
    }

    public function createContactConversationLookup(TransientLogThrottle $logThrottle): ContactConversationLookupInterface
    {
        return new ConversationsClient($this->getTransport($logThrottle));
    }

    public function createConversationWriteClient(): ConversationWriteClientInterface
    {
        return new ConversationWriteClient(
            $this->getSdkClient(),
            $this->getConfig(),
            $this->getCustomerMapper(),
        );
    }

    public function createMailboxesClient(TransientLogThrottle $logThrottle): MailboxesClientInterface
    {
        return new MailboxesClient($this->getTransport($logThrottle));
    }

    public function createUsersClient(TransientLogThrottle $logThrottle): AgentsClientInterface
    {
        return new UsersClient($this->getTransport($logThrottle));
    }

    public function createConnectivityClient(TransientLogThrottle $logThrottle): ConnectivityClientInterface
    {
        return new ConnectivityClient($this->getTransport($logThrottle));
    }

    private function getTransport(TransientLogThrottle $logThrottle): HelpScoutHttpTransport
    {
        return $this->transport ??= new HelpScoutHttpTransport(
            $this->getConfig(),
            $this->getSdkClient(),
            \app(HttpFactory::class),
            new HelpScoutErrorHandler($logThrottle),
        );
    }

    private function getSdkClient(): ApiClient
    {
        return $this->sdkClient ??= $this->createSdkClient();
    }

    private function getConfig(): HelpScoutConfig
    {
        return $this->config ??= $this->createConfig();
    }

    private function getCustomerMapper(): CustomerMapper
    {
        return $this->customerMapper ??= new CustomerMapper(
            new NameFormatterService(),
            new PhoneFormatterService(),
        );
    }

    private function createSdkClient(): ApiClient
    {
        if (!IntegrationCredentials::areSet(IntegrationCredentials::HELPSCOUT)) {
            throw new InvalidConfigurationException('helpscout.auth.appSecret', 'HelpScout app secret (HELPSCOUT_APP_SECRET) is blank');
        }

        /** @var array<string, mixed> $authConfig */
        $authConfig = \config('helpscout.auth', []);

        $builder = new NoRetryRestClientBuilder([
            'auth' => $authConfig,
            'guzzle' => ['timeout' => $this->getConfig()->timeoutSeconds],
        ], $this->sdkTransport);

        return new ApiClient($builder->build());
    }

    private function createConfig(): HelpScoutConfig
    {
        return new HelpScoutConfig(
            mailboxes: $this->validateMailboxes(),
            timeoutSeconds: Config::integer('helpscout.timeout_seconds', 30),
            retryAttempts: Config::integer('helpscout.retry_attempts', 3),
        );
    }

    /**
     * @return array<string, int>
     *
     * @throws InvalidConfigurationException
     */
    private function validateMailboxes(): array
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
}
