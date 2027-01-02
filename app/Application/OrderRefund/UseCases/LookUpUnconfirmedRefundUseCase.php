<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\UseCases;

use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Application\OrderRefund\Services\RefundAssessmentService;
use App\Application\OrderRefund\Services\RefundProgressService;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Resolvers\RefundLookTimesResolver;
use App\Domain\Shared\ValueObjects\Deadline;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class LookUpUnconfirmedRefundUseCase
{
    private const int RETRY_FAILED_READ_SECONDS = 60;

    private const int GIVE_UP_AFTER_SECONDS = 86400;

    private const string NOT_FOUND = 'ShopWired did not confirm the refund and it has not appeared on the order.';

    private const string UNREADABLE = 'ShopWired did not confirm the refund and the order could not be read for a day.';

    public function __construct(
        private StaffRefundRepositoryInterface $refunds,
        private RefundAssessmentService $assessment,
        private RefundProgressService $progress,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AbstractApiException when the order cannot be read, which proves nothing about the refund
     * @throws DatabaseExceptionInterface
     */
    public function execute(string $staffRefundId, DateTimeImmutable $now): void
    {
        $this->logger->info('Looking for an unconfirmed refund in ShopWired', ['staff_refund_id' => $staffRefundId]);

        $refund = $this->refunds->get($staffRefundId);
        if ($refund->state !== RefundState::Unconfirmed || ($refund->nextLookAt !== null && $refund->nextLookAt > $now)) {
            return;
        }

        $shown = $this->look($refund, $now);
        if ($shown === null) {
            $this->planNextLook($refund, $now);
        } else {
            $this->progress->shown($refund, $shown);
        }

        $this->logger->info('Looked for the refund', ['found' => $shown !== null, 'looks' => $refund->looks + 1]);
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    private function look(StaffRefundDTO $refund, DateTimeImmutable $now): ?OrderRefund
    {
        try {
            return $this->assessment->findSent($refund);
        } catch (AbstractApiException $e) {
            if ($now->getTimestamp() - self::sentAt($refund)->getTimestamp() > self::GIVE_UP_AFTER_SECONDS) {
                $this->progress->notMade($refund, RefundState::Missing, self::UNREADABLE, $now);
            } else {
                $this->refunds->planLook($refund->id, $refund->looks, Deadline::after($now, self::RETRY_FAILED_READ_SECONDS)->at);
            }

            throw $e;
        }
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    private function planNextLook(StaffRefundDTO $refund, DateTimeImmutable $now): void
    {
        $looks = $refund->looks + 1;
        $next = RefundLookTimesResolver::next(self::sentAt($refund), $looks);

        if ($next === null) {
            $this->progress->notMade($refund, RefundState::Missing, self::NOT_FOUND, $now);
        } else {
            $this->refunds->planLook($refund->id, $looks, $next);
        }
    }

    private static function sentAt(StaffRefundDTO $refund): DateTimeImmutable
    {
        return $refund->sendingAt ?? $refund->queuedAt;
    }
}
