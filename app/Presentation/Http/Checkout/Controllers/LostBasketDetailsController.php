<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checkout\Controllers;

use App\Application\Checkout\UseCases\GetLostBasketDetailsUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Presentation\Http\Checkout\Resources\LostBasketDetailsResource;

/**
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws ExternalServiceUnavailableException
 * @throws MalformedStoredDataException
 */
final readonly class LostBasketDetailsController
{
    public function __construct(
        private GetLostBasketDetailsUseCase $useCase,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MalformedStoredDataException
     */
    public function __invoke(int $shopwiredOrderId): LostBasketDetailsResource
    {
        return new LostBasketDetailsResource($this->useCase->execute(IntId::from($shopwiredOrderId)));
    }
}
