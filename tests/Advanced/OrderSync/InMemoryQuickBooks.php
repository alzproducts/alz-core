<?php

declare(strict_types=1);

namespace Tests\Advanced\OrderSync;

use App\Application\QuickBooks\OrderSync\DTOs\ExistingDocumentDTO;
use App\Application\QuickBooks\OrderSync\DTOs\PostableDocumentDTO;
use App\Application\QuickBooks\OrderSync\Results\DocumentLookupResult;
use App\Application\QuickBooks\OrderSync\Results\ItemLookupResult;
use App\Domain\Catalog\Product\ValueObjects\Sku;

/**
 * The QuickBooks company: it accepts a second document with the same number, as the real one does.
 */
final class InMemoryQuickBooks
{
    public const int CALL_SECONDS = 60;

    // intentional: a timed-out post can still land for this long, as OrderSyncDeadlineResolver assumes.
    private const int LATE_LANDING_SECONDS = 120;

    /** @var list<SentDocument> */
    private array $sent = [];

    /** @var array<string, true> */
    private array $missingSkus = [];

    public function __construct(private readonly SimulatedClock $clock) {}

    public function switchItem(string $sku): void
    {
        if (isset($this->missingSkus[$sku])) {
            unset($this->missingSkus[$sku]);
        } else {
            $this->missingSkus[$sku] = true;
        }
    }

    public function restoreItems(): void
    {
        $this->missingSkus = [];
    }

    public function send(PostableDocumentDTO $document): SentDocument
    {
        $sent = new SentDocument(
            new ExistingDocumentDTO($document->draft->core->docNumber, 'qbo-' . (\count($this->sent) + 1), $document->draft->docType()),
            $this->clock->in(self::CALL_SECONDS + self::LATE_LANDING_SECONDS),
        );
        $this->sent[] = $sent;

        return $sent;
    }

    public function land(SentDocument $sent): void
    {
        $sent->land($this->clock->now());
    }

    /**
     * @param list<string> $docNumbers
     */
    public function findDocuments(array $docNumbers): DocumentLookupResult
    {
        $landed = \array_filter($this->sent, fn(SentDocument $sent): bool => $sent->landedBy($this->clock->now()));
        $documents = \array_map(static fn(SentDocument $sent): ExistingDocumentDTO => $sent->document, $landed);

        return new DocumentLookupResult(\array_values(\array_filter(
            $documents,
            static fn(ExistingDocumentDTO $document): bool => \in_array($document->docNumber, $docNumbers, true),
        )));
    }

    /**
     * @param list<Sku> $skus
     */
    public function findItems(array $skus): ItemLookupResult
    {
        $found = [];
        foreach ($skus as $sku) {
            if (! isset($this->missingSkus[$sku->value])) {
                $found[] = ['name' => $sku->value, 'id' => "item-{$sku->value}"];
            }
        }

        return ItemLookupResult::fromMatches($skus, $found);
    }

    /**
     * @return list<string> the ids of every document the order has, or will have once a late post lands
     */
    public function documentIdsOf(int $reference): array
    {
        $ids = [];
        foreach ($this->sent as $sent) {
            if ($sent->document->docNumber === "A{$reference}") {
                $ids[] = $sent->document->qboId;
            }
        }

        return $ids;
    }
}
