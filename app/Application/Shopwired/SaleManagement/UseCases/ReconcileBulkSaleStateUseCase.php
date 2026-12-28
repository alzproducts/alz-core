<?php

declare(strict_types=1);

namespace App\Application\Shopwired\SaleManagement\UseCases;

use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class ReconcileBulkSaleStateUseCase
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private SaleReconciliationDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
        private int $saleCategoryId,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(): void
    {
        $this->logger->info('Reconciling bulk sale state');

        $driftedIds = $this->productRepo->getAllProductsWithSaleStateDrift($this->saleCategoryId);
        $count = \count($driftedIds);

        foreach ($driftedIds as $id) {
            $this->dispatcher->dispatchReconciliation(IntId::from($id));
        }

        $this->logger->info('Bulk sale state reconciliation completed', [
            'dispatched' => $count,
        ]);
    }
}
