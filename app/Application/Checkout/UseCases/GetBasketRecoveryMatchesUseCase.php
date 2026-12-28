<?php

declare(strict_types=1);

namespace App\Application\Checkout\UseCases;

use App\Application\Checkout\DTOs\BasketRecoveryMatchDTO;
use App\Application\Contracts\Checkout\BasketRecoveryQueryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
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
     * @throws DatabaseExceptionInterface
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
