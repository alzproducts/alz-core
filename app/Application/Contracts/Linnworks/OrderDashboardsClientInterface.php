<?php

declare(strict_types=1);

namespace App\Application\Contracts\Linnworks;

use App\Application\Linnworks\DTOs\LinnworksOrderRefundDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderRelationDTO;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

interface OrderDashboardsClientInterface
{
    /**
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getProcessedOrderIdsByOrderDate(
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): array;

    /**
     * @return list<Guid>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getOpenOrderIds(): array;

    /**
     * @return list<LinnworksOrderRelationDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getOrderRelations(): array;

    /**
     * @return list<LinnworksOrderRefundHeaderDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getRefundHeaders(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    /**
     * @return list<LinnworksOrderRefundDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getRefunds(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    /**
     * @return list<LinnworksOrderReturnDTO>
     *
     * @throws InvalidApiResponseException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     */
    public function getReturns(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;
}
