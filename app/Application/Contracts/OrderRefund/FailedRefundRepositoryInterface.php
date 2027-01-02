<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Application\OrderRefund\DTOs\FailedRefundDTO;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundStep;
use DateTimeImmutable;

interface FailedRefundRepositoryInterface
{
    /**
     * @return bool false when the step is already listed as failed
     *
     * @throws DatabaseExceptionInterface
     */
    public function record(string $staffRefundId, RefundStep $step, string $reason, DateTimeImmutable $now): bool;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function clear(string $staffRefundId, RefundStep $step): void;

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function get(string $id): FailedRefundDTO;

    /**
     * @return list<FailedRefundDTO> newest first
     *
     * @throws DatabaseExceptionInterface
     */
    public function all(): array;

    /**
     * @return list<RefundStep>
     *
     * @throws DatabaseExceptionInterface
     */
    public function stepsOf(string $staffRefundId): array;
}
