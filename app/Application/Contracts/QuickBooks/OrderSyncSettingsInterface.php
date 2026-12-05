<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\DocumentRunLabelsDTO;
use App\Domain\Exceptions\InvalidConfigurationException;
use DateTimeImmutable;

interface OrderSyncSettingsInterface
{
    /**
     * @throws InvalidConfigurationException
     */
    public function backfillFloor(): ?DateTimeImmutable;

    /**
     * @throws InvalidConfigurationException
     */
    public function runLabels(): DocumentRunLabelsDTO;
}
