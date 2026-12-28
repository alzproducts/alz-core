<?php

declare(strict_types=1);

namespace Tests\Advanced\SellingPrices;

use App\Application\Contracts\Shopwired\PriceUpdateClientInterface;
use App\Application\Shopwired\PricingUpdate\Results\PriceUpdateClientResult;
use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use Override;

/**
 * ShopWired itself: the prices customers pay, changed only by the batches it saves.
 *
 * @phpstan-import-type SaveTry from PriceSaveHistory
 */
final class InMemoryShopwired implements PriceUpdateClientInterface
{
    // intentional: far fewer than ShopWired's 15, so that a save of a few SKUs spans several batches.
    private const int SKUS_IN_A_BATCH = 2;

    private const array HEALTHY = ['batches' => [], 'readBackFails' => false, 'webhookFollows' => false];

    /** @var SaveTry */
    private array $faults = self::HEALTHY;

    private ?string $unknownSku = null;

    /** Whether part of this save was saved with neither an answer nor a read-back to show it. */
    public private(set) bool $hasLostAnswer = false;

    public function __construct(public private(set) ShopPrices $prices) {}

    /**
     * @param string|null $unknownSku one ShopWired answers "not updated" for, on every try
     */
    public function startSave(?string $unknownSku): void
    {
        $this->unknownSku = $unknownSku;
        $this->hasLostAnswer = false;
    }

    /**
     * @param SaveTry|null $faults null for a healthy try
     */
    public function startTry(?array $faults): void
    {
        $this->faults = $faults ?? self::HEALTHY;
    }

    #[Override]
    public function updatePrices(array $commands): PriceUpdateClientResult
    {
        $results = [];
        $failures = [];
        foreach (\array_chunk($commands, self::SKUS_IN_A_BATCH) as $place => $batch) {
            $fault = BatchFault::from($this->faults['batches'][$place] ?? 0);
            $answers = \array_map($this->save(...), match ($fault) {
                BatchFault::Refused => [],
                BatchFault::AnswerLostAfterFirstSku => \array_slice($batch, 0, 1),
                BatchFault::None, BatchFault::AnswerLost => $batch,
            });

            if ($fault === BatchFault::None) {
                $results = [...$results, ...$answers];
            } else {
                $failures[] = new ExternalServiceUnavailableException('Shopwired');
                $this->hasLostAnswer = $this->hasLostAnswer || ($fault !== BatchFault::Refused && $this->faults['readBackFails']);
            }
        }

        return new PriceUpdateClientResult($results, $failures);
    }

    /**
     * The first read of a try is the read-back after the price write, the only one that fails.
     */
    public function read(): Product
    {
        if ($this->faults['readBackFails']) {
            $this->faults['readBackFails'] = false;

            throw new ExternalServiceUnavailableException('Shopwired');
        }

        return $this->prices->product();
    }

    private function save(UpdatePriceCommand $command): PriceUpdateItemResult
    {
        if ($command->sku->value === $this->unknownSku) {
            return new PriceUpdateItemResult($command->sku, updated: false);
        }

        $this->prices = $this->prices->with($command);

        return new PriceUpdateItemResult($command->sku, updated: true);
    }
}
