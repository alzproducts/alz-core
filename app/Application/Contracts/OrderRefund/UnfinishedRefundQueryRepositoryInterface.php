<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use DateTimeImmutable;

/**
 * Finds refunds whose queued job was lost or is due again. Every list holds staff refund IDs.
 */
interface UnfinishedRefundQueryRepositoryInterface
{
    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    public function queuedUntouchedSince(DateTimeImmutable $time): array;

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    public function sendingSince(DateTimeImmutable $time): array;

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    public function dueForLook(DateTimeImmutable $now): array;

    /**
     * @return list<string> made refunds with a later step that is neither done nor listed as failed
     *
     * @throws DatabaseExceptionInterface
     */
    public function stepsUntouchedSince(DateTimeImmutable $time): array;
}
