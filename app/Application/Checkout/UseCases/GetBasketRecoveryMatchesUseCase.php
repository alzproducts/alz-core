<?php

declare(strict_types=1);

namespace App\Application\Checkout\UseCases;

use App\Application\Checkout\DTOs\BasketRecoveryMatchDTO;
use App\Application\Contracts\Checkout\BasketRecoveryQueryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Psr\Log\LoggerInterface;

final readonly class GetBasketRecoveryMatchesUseCase
{
    public function __construct(
        private BasketRecoveryQueryInterface $recoveryQuery,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<BasketRecoveryMatchDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MalformedStoredDataException
     */
    public function execute(int $scopeWindowDays, bool $onlyNeedsUpdate): array
    {
        $this->logger->info('Getting basket recovery matches', [
            'scope_window_days' => $scopeWindowDays,
            'only_needs_update' => $onlyNeedsUpdate,
        ]);

        return $this->recoveryQuery->getMatches($scopeWindowDays, $onlyNeedsUpdate);
    }
}
