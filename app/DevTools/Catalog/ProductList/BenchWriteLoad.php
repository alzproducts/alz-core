<?php

declare(strict_types=1);

namespace App\DevTools\Catalog\ProductList;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use RuntimeException;

final readonly class BenchWriteLoad
{
    public function __construct(
        private CatalogueWriter $catalogue,
        private StockMirrorWriter $stockMirror,
        private CostPriceWriter $costPrices,
        private SupplierSyncWriter $supplierSync,
        private PopularitySnapshotWriter $popularity,
        private CatalogueRowsSnapshot $catalogueRows,
    ) {}

    /**
     * @return list<string>
     *
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function captureBaseline(): array
    {
        $this->catalogue->captureBaseline();
        $this->catalogueRows->capture();
        $this->stockMirror->captureBaseline();
        $this->costPrices->captureBaseline();
        $this->supplierSync->captureBaseline();

        return $this->popularity->captureBaseline()
            ? []
            : ['popularity_snapshot skipped: snapshots dated today already exist, and a second write today would collide.'];
    }

    /**
     * @return list<BenchWriter>
     */
    public static function writers(float $onceDelaySeconds): array
    {
        return [
            BenchWriter::every(BenchWriteKind::ProductWebhookUpsert, 2.0, 1.0),
            BenchWriter::every(BenchWriteKind::StockMirror, 30.0, 5.0),
            BenchWriter::every(BenchWriteKind::CostPriceUpdate, 60.0, 10.0),
            BenchWriter::every(BenchWriteKind::SupplierSync, 60.0, 40.0),
            BenchWriter::every(BenchWriteKind::CategoryWebhook, 300.0, 15.0),
            BenchWriter::once(BenchWriteKind::DailySyncVariationReplace, $onceDelaySeconds),
            BenchWriter::once(BenchWriteKind::PopularitySnapshot, $onceDelaySeconds + 30.0),
        ];
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function perform(BenchWriteKind $kind): void
    {
        match ($kind) {
            BenchWriteKind::ProductWebhookUpsert => $this->catalogue->webhookUpsert(),
            BenchWriteKind::StockMirror => $this->stockMirror->mirror(),
            BenchWriteKind::CostPriceUpdate => $this->costPrices->update(),
            BenchWriteKind::SupplierSync => $this->supplierSync->sync(),
            BenchWriteKind::CategoryWebhook => $this->catalogue->categoryWebhook(),
            BenchWriteKind::DailySyncVariationReplace => $this->catalogue->replaceVariations($this->catalogue->loadCatalogue()),
            BenchWriteKind::PopularitySnapshot => $this->popularity->write(),
        };
    }

    /**
     * @throws RuntimeException
     * @throws DatabaseExceptionInterface
     */
    public function restore(): void
    {
        $this->stockMirror->restore();
        $this->costPrices->restore();
        $this->popularity->restore();
        $this->catalogueRows->restore();
    }
}
