<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\OrderRefund\UseCases\ListFailedRefundsUseCase;
use App\Application\OrderRefund\UseCases\RetryFailedRefundUseCase;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Presentation\Http\Api\Resources\FailedRefundResource;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class FailedRefundController
{
    public function __construct(
        private ListFailedRefundsUseCase $listFailed,
        private RetryFailedRefundUseCase $retryFailed,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function index(): AnonymousResourceCollection
    {
        return FailedRefundResource::collection($this->listFailed->execute());
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function retry(string $id): JsonResponse
    {
        $this->retryFailed->execute($id, new DateTimeImmutable());

        return new JsonResponse(['message' => 'Refund queued again.'], JsonResponse::HTTP_ACCEPTED);
    }
}
