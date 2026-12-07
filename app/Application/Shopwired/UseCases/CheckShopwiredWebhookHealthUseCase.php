<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases;

use App\Application\Contracts\Shopwired\WebhookClientInterface;
use App\Application\Shopwired\DTOs\WebhookDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

final readonly class CheckShopwiredWebhookHealthUseCase
{
    private const string WEBHOOKS_ADMIN_URL = 'https://admin.myshopwired.uk/business/api-webhooks';

    public function __construct(
        private WebhookClientInterface $webhookClient,
        private LoggerInterface $logger,
        private Dispatcher $eventDispatcher,
    ) {}

    /**
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function execute(): void
    {
        $this->logger->info('Checking ShopWired webhook health');

        $webhooks = $this->webhookClient->listWebhooks();

        $unhealthy = \array_filter($webhooks, static fn(WebhookDTO $w): bool => ! $w->isHealthy());

        if ($unhealthy === []) {
            $this->logger->info('ShopWired webhook health check passed — all webhooks healthy', [
                'count' => \count($webhooks),
            ]);

            return;
        }

        $this->logUnhealthy(\count($unhealthy), \count($webhooks));

        $this->alertManager($unhealthy, \count($webhooks));
    }

    private function logUnhealthy(int $unhealthyCount, int $totalCount): void
    {
        $this->logger->warning('ShopWired webhook health check failed — unhealthy webhooks detected', [
            'unhealthy_count' => $unhealthyCount,
            'total_count' => $totalCount,
        ]);
    }

    /**
     * @param array<int, WebhookDTO> $unhealthy
     */
    private function alertManager(array $unhealthy, int $totalCount): void
    {
        $this->eventDispatcher->dispatch(new ManagerAlertEvent(
            title: 'ShopWired Webhooks Unhealthy',
            message: \sprintf(
                '%d of %d ShopWired webhook(s) are disabled or unverified. Data sync may be silently failing. Re-enable them at: %s',
                \count($unhealthy),
                $totalCount,
                self::WEBHOOKS_ADMIN_URL,
            ),
            firedAt: new DateTimeImmutable(),
            context: self::describeWebhooks($unhealthy),
        ));
    }

    /**
     * @param array<int, WebhookDTO> $webhooks
     * @return array<string, string>
     */
    private static function describeWebhooks(array $webhooks): array
    {
        $context = [];
        foreach ($webhooks as $webhook) {
            $context["webhook_{$webhook->id}"] = \sprintf(
                '%s → %s (enabled: %s, verified: %s)',
                $webhook->topic,
                $webhook->address,
                $webhook->enabled ? 'yes' : 'no',
                $webhook->verified ? 'yes' : 'no',
            );
        }

        return $context;
    }
}
