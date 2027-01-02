<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Services;

use App\Application\Contracts\OrderRefund\LinnworksRefundClientInterface;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\ValidationFailedException;

final readonly class RefundLinnworksStepService
{
    public function __construct(
        private LinnworksRefundClientInterface $linnworks,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws ValidationFailedException when Linnworks does not show the refund as made afterwards
     */
    public function run(StaffRefundDTO $refund): void
    {
        if ($this->isActioned($refund)) {
            return;
        }

        $this->linnworks->action($refund->tag->linnworksRefundId, $refund->linnworksOrderId);

        if (! $this->isActioned($refund)) {
            throw new ValidationFailedException('Linnworks took the request but still shows the refund as not made.');
        }
    }

    /**
     * @phpstan-impure
     *
     * @throws AbstractApiException
     * @throws ValidationFailedException
     */
    private function isActioned(StaffRefundDTO $refund): bool
    {
        $booked = $this->linnworks->find($refund->tag->linnworksRefundId)
            ?? throw new ValidationFailedException('Linnworks no longer has this refund.');

        return $booked->actioned;
    }
}
