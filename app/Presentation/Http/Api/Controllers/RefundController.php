<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\OrderRefund\UseCases\ListBookedRefundsUseCase;
use App\Application\OrderRefund\UseCases\PreviewRefundUseCase;
use App\Application\OrderRefund\UseCases\StartRefundUseCase;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\Resources\BookedRefundResource;
use App\Presentation\Http\Api\Resources\RefundPreviewResource;
use App\Presentation\Http\Api\Resources\StaffRefundResource;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class RefundController
{
    public function __construct(
        private ListBookedRefundsUseCase $listBooked,
        private PreviewRefundUseCase $preview,
        private StartRefundUseCase $startRefund,
    ) {}

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function index(): AnonymousResourceCollection
    {
        return BookedRefundResource::collection($this->listBooked->execute());
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     */
    public function show(int $linnworksRefundId): RefundPreviewResource
    {
        return new RefundPreviewResource($this->preview->execute($linnworksRefundId, new DateTimeImmutable()));
    }

    /**
     * @throws AbstractApiException
     * @throws DatabaseExceptionInterface
     * @throws ValidationFailedException
     */
    public function start(int $linnworksRefundId, Request $request): JsonResponse
    {
        return new StaffRefundResource($this->startRefund->execute($linnworksRefundId, new DateTimeImmutable()))
            ->toResponse($request)
            ->setStatusCode(JsonResponse::HTTP_ACCEPTED);
    }
}
