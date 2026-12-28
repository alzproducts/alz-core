<?php

declare(strict_types=1);

namespace Tests\Advanced\Stock;

use App\Application\Inventory\UseCases\SyncDeltaStockToShopwiredUseCase;
use App\Application\Inventory\UseCases\SyncFullStockToShopwiredUseCase;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Infrastructure\Shopwired\Clients\StockClient;
use DateTimeImmutable;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Linnworks, ShopWired and alz-core's own copy, joined by the real syncs and the real StockClient. The shop starts at
 * zero and Linnworks at one for every SKU, so the first sync pushes two batches.
 */
final readonly class StockSyncWorld
{
    /** More than StockClient sends in one batch, and fewer than fill two. */
    public const int SKUS = 18;

    public InMemoryShop $shop;

    public InMemoryStockRepository $local;

    public InMemoryLinnworks $linnworks;

    private SyncDeltaStockToShopwiredUseCase $changesSync;

    private SyncFullStockToShopwiredUseCase $fullSync;

    public function __construct()
    {
        $skus = \array_map(self::sku(...), \range(0, self::SKUS - 1));
        $empty = \array_fill_keys($skus, 0);
        $this->shop = new InMemoryShop($empty);
        $this->local = new InMemoryStockRepository($empty);
        // intentional: recent, since the changes sync never looks back more than an hour before now.
        $this->linnworks = new InMemoryLinnworks(new DateTimeImmutable('-30 minutes'));
        foreach ($skus as $sku) {
            $this->linnworks->setStock($sku, 1);
        }

        $client = new StockClient($this->shop);
        $lock = new FreeLock();
        $logger = new NullLogger();
        $this->changesSync = new SyncDeltaStockToShopwiredUseCase(
            $this->linnworks,
            $this->local,
            new InMemorySyncCursor(),
            $client,
            $lock,
            $logger,
        );
        $this->fullSync = new SyncFullStockToShopwiredUseCase($this->linnworks, $this->local, $client, $lock, $logger);
    }

    public static function sku(int $number): string
    {
        return "SKU-{$number}";
    }

    /**
     * @param list<PushReply> $replies
     */
    public function sync(bool $full, array $replies = [], bool $workerDies = false): void
    {
        $this->shop->prepareNextPush($replies, $workerDies);

        try {
            $full ? $this->fullSync->execute() : $this->changesSync->execute();
        } catch (Throwable $stopped) {
            $aLaterSyncRetries = $stopped instanceof AbstractApiException || $stopped instanceof WorkerDiedException;
            if (! $aLaterSyncRetries) {
                throw $stopped;
            }
        }
    }
}
