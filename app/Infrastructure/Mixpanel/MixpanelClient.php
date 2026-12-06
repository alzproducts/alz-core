<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel;

use App\Application\Contracts\MixpanelClientInterface;
use App\Domain\AdSpend\Enums\AdSource;
use App\Domain\AdSpend\ValueObjects\CampaignMetrics;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\PayloadSerializationException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Infrastructure\Mixpanel\Contracts\MixpanelTransportInterface;
use App\Infrastructure\Mixpanel\DTOs\MixpanelAdSpendEventDTO;
use App\Infrastructure\Mixpanel\DTOs\MixpanelCheckoutCompletedDTO;
use App\Infrastructure\Mixpanel\DTOs\MixpanelProductPurchasedDTO;
use App\Infrastructure\Support\CsvFormatter;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use JsonException;

final readonly class MixpanelClient implements MixpanelClientInterface
{
    private const string FRONTEND_TRACKING_START_DATE = '2025-10-01';

    public function __construct(
        private MixpanelTransportInterface $transport,
        private MixpanelConfig $config,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     */
    public function verifyConnectivity(): void
    {
        $this->transport->request(
            method: 'GET',
            url: MixpanelConfig::MAIN_API_URL . '/api/app/me',
            retry: false,
        );
    }

    /**
     * @param array<int, CampaignMetrics> $campaigns
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws PayloadSerializationException
     */
    public function importCampaigns(array $campaigns, AdSource $source): void
    {
        if (\count($campaigns) === 0) {
            return;
        }

        $payload = \array_map(
            static fn(CampaignMetrics $campaign): array => MixpanelAdSpendEventDTO::fromCampaignMetrics($campaign, $source)->toMixpanelFormat(),
            $campaigns,
        );

        $this->transport->request(
            method: 'POST',
            url: "{$this->config->dataApiBaseUrl}/import?project_id={$this->config->projectId}",
            body: $this->encodeJson($payload),
            contentType: 'application/json',
        );
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string>> $rows
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function replaceLookupTable(string $tableKey, array $headers, array $rows): void
    {
        if (!\array_key_exists($tableKey, $this->config->lookupTableIds)) {
            throw new InvalidConfigurationException(
                "mixpanel.lookup_table_ids.{$tableKey}",
                "Unknown lookup table key: {$tableKey}. Available keys: " . \implode(', ', \array_keys($this->config->lookupTableIds)),
            );
        }

        $tableId = $this->config->lookupTableIds[$tableKey];
        $csv = CsvFormatter::format($headers, $rows);

        $this->transport->request(
            method: 'PUT',
            url: "{$this->config->dataApiBaseUrl}/lookup-tables/{$tableId}?project_id={$this->config->projectId}",
            body: $csv,
            contentType: 'text/csv',
        );
    }

    /**
     * @return list<string>
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     */
    public function getExistingOrderHashes(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $eventFilter = '["Checkout Completed"]';

        $queryParams = \http_build_query([
            'project_id' => $this->config->projectId,
            'from_date' => $from->format('Y-m-d'),
            'to_date' => $to->format('Y-m-d'),
            'event' => $eventFilter,
        ]);

        $response = $this->transport->request(
            method: 'GET',
            url: "{$this->config->exportApiBaseUrl}/api/2.0/export?{$queryParams}",
        );

        $body = $response->body();

        if (\mb_trim($body) === '') {
            $frontendTrackingStart = new DateTimeImmutable(self::FRONTEND_TRACKING_START_DATE);

            if ($to < $frontendTrackingStart) {
                Log::info('Mixpanel export returned empty response - expected for pre-frontend-tracking period', [
                    'from' => $from->format('Y-m-d'),
                    'to' => $to->format('Y-m-d'),
                    'frontend_tracking_start' => self::FRONTEND_TRACKING_START_DATE,
                ]);

                return [];
            }

            if ($this->config->allowEmptyExport) {
                Log::warning('Mixpanel export returned empty response - proceeding due to allowEmptyExport', [
                    'from' => $from->format('Y-m-d'),
                    'to' => $to->format('Y-m-d'),
                ]);

                return [];
            }

            Log::warning('Mixpanel export returned empty response', [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ]);

            throw new UnexpectedApiResultException(
                'Mixpanel',
                'Export returned empty result - cannot proceed without deduplication data',
            );
        }

        return $this->parseJsonlOrderHashes($body);
    }

    /**
     * @param array<int, Order> $orders
     * @param array<int, bool> $customerTradeMap
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws PayloadSerializationException
     */
    public function importOrders(array $orders, array $customerTradeMap): void
    {
        if (\count($orders) === 0) {
            return;
        }

        $events = $this->buildOrderEvents($orders, $customerTradeMap);

        if (\count($events) === 0) {
            return;
        }

        $this->transport->request(
            method: 'POST',
            url: "{$this->config->dataApiBaseUrl}/import?project_id={$this->config->projectId}",
            body: $this->encodeJson($events),
            contentType: 'application/json',
        );
    }

    /**
     * @param array<int, Order> $orders
     * @param array<int, bool> $customerTradeMap
     *
     * @return list<array<string, mixed>>
     */
    private function buildOrderEvents(array $orders, array $customerTradeMap): array
    {
        $events = [];

        foreach ($orders as $order) {
            $isBusinessUser = $customerTradeMap[$order->customer->id] ?? false;

            $checkoutDto = MixpanelCheckoutCompletedDTO::fromOrder(
                $order,
                $this->config->frontendOrderHashSalt,
                $isBusinessUser,
            );
            $events[] = $checkoutDto->toMixpanelFormat();

            if ($order->products !== null) {
                foreach ($order->products as $product) {
                    $productDto = MixpanelProductPurchasedDTO::fromOrderProduct(
                        $order,
                        $product,
                        $this->config->frontendOrderHashSalt,
                        $isBusinessUser,
                    );
                    $events[] = $productDto->toMixpanelFormat();
                }
            }
        }

        return $events;
    }

    /**
     * @param array<int, array<string, mixed>> $payload
     *
     * @throws PayloadSerializationException
     */
    private function encodeJson(array $payload): string
    {
        try {
            return \json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            Log::error('Mixpanel payload encoding failed', [
                'error' => $e->getMessage(),
            ]);

            throw new PayloadSerializationException('Mixpanel', $e->getMessage(), $e);
        }
    }

    /**
     * @return list<string>
     *
     * @throws UnexpectedApiResultException
     */
    private function parseJsonlOrderHashes(string $jsonl): array
    {
        $lines = \explode("\n", \mb_trim($jsonl));
        $hashes = [];
        $eventsProcessed = 0;
        $eventsMissingHash = 0;

        foreach ($lines as $lineNumber => $line) {
            $line = \mb_trim($line);

            if ($line === '') {
                continue;
            }

            try {
                /** @var array{properties?: array{order_id_hashed?: string}} $event */
                $event = \json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                Log::error('Mixpanel export JSONL parse error', [
                    'line' => $lineNumber + 1,
                    'content' => \mb_substr($line, 0, 100),
                    'error' => $e->getMessage(),
                ]);

                throw new UnexpectedApiResultException(
                    'Mixpanel',
                    "Invalid JSONL on line {$lineNumber}: {$e->getMessage()}",
                    $e,
                );
            }

            $eventsProcessed++;
            $orderHash = $event['properties']['order_id_hashed'] ?? null;

            if (!\is_string($orderHash) || $orderHash === '') {
                $eventsMissingHash++;
                Log::error('Mixpanel event missing order_id_hashed property', [
                    'line' => $lineNumber + 1,
                    'event_properties' => \array_keys($event['properties'] ?? []),
                ]);

                continue;
            }

            $hashes[$orderHash] = true;
        }

        if ($eventsProcessed > 0 && $hashes === []) {
            Log::critical('All Mixpanel Checkout Completed events missing order_id_hashed', [
                'events_processed' => $eventsProcessed,
                'events_missing_hash' => $eventsMissingHash,
            ]);

            throw new UnexpectedApiResultException(
                'Mixpanel',
                "Processed {$eventsProcessed} Checkout Completed events but none had valid order_id_hashed. "
                . 'Frontend tracking may be broken — investigate immediately.',
            );
        }

        return \array_keys($hashes);
    }
}
