<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checkout\Controllers;

use App\Application\Checkout\UseCases\CaptureBasketSnapshotUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Presentation\Http\Checkout\Mappers\BasketSnapshotMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class CheckoutSnapshotController
{
    public function __construct(
        private BasketSnapshotMapper $mapper,
        private CaptureBasketSnapshotUseCase $useCase,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws MalformedStoredDataException When delivery_date bypasses DTO validation
     */
    public function __invoke(Request $request): Response
    {
        $this->useCase->execute($this->mapper->toCommand($request));

        return new Response('', Response::HTTP_CREATED);
    }
}
