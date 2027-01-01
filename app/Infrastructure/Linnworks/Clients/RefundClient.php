<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Clients;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use App\Infrastructure\Linnworks\Queries\BookedRefundsQuery;
use App\Infrastructure\Linnworks\Requests\ActionRefundRequest;
use Override;

final readonly class RefundClient implements LinnworksRefundClientInterface
{
    private const string ENDPOINT_ACTION = '/api/ReturnsRefunds/ActionRefund';

    public function __construct(
        private LinnworksTransportInterface $transport,
        private DashboardsClient $dashboardsClient,
    ) {}

    /**
     * @return list<LinnworksRefundDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    #[Override]
    public function booked(): array
    {
        return $this->dashboardsClient->execute(BookedRefundsQuery::notYetMade());
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    #[Override]
    public function find(int $refundId): ?LinnworksRefundDTO
    {
        return $this->dashboardsClient->execute(BookedRefundsQuery::withId($refundId))[0] ?? null;
    }

    /**
     * @return list<LinnworksRefundDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    #[Override]
    public function onOrder(Guid $orderId): array
    {
        return $this->dashboardsClient->execute(BookedRefundsQuery::onOrder($orderId));
    }

    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    #[Override]
    public function action(int $refundId, Guid $orderId): void
    {
        $this->transport->post(self::ENDPOINT_ACTION, new ActionRefundRequest($refundId, $orderId)->toArray());
    }
}
