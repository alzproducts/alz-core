<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

use Closure;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Webmozart\Assert\Assert;

/**
 * One ShopWired product behind the web API. A write replaces the whole filter map or the whole custom field map. A read gives
 * each map only when the request embeds it, and leaves out what a request's list of fields does not name.
 *
 * @phpstan-import-type Filters from ShopProduct
 * @phpstan-import-type Fields from ShopProduct
 */
final class InMemoryShopwired
{
    public const int PRODUCT_ID = 12;

    private const string ENDPOINT = 'products/' . self::PRODUCT_ID;

    private ?UpdateFault $fault = null;

    /** @var (Closure(): void)|null */
    private ?Closure $afterNextRead = null;

    public function __construct(
        public private(set) ShopProduct $product,
    ) {}

    public function editByStaff(ShopProduct $product): void
    {
        $this->product = $product;
    }

    /**
     * @param (Closure(): void)|null $betweenReadAndWrite
     */
    public function prepareForUpdate(?UpdateFault $fault, ?Closure $betweenReadAndWrite = null): void
    {
        $this->fault = $fault;
        $this->afterNextRead = $betweenReadAndWrite;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function read(string $endpoint, array $query = []): Response
    {
        Assert::same($endpoint, self::ENDPOINT);

        if ($this->fault === UpdateFault::ReadFails) {
            throw $this->fault->failure();
        }

        $answer = self::answer($this->payload($query));
        $interruption = $this->afterNextRead;
        $this->afterNextRead = null;

        if ($interruption !== null) {
            $interruption();
        }

        return $answer;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function write(string $endpoint, array $data = []): Response
    {
        Assert::same($endpoint, self::ENDPOINT);
        Assert::notSame($this->fault, UpdateFault::ReadFails, 'An update wrote after its read had failed.');

        if ($this->fault === null || $this->fault->savesTheChange()) {
            $this->save($data);
        }

        return $this->fault === null ? self::answer($this->payload([])) : throw $this->fault->failure();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(array $data): void
    {
        // intentional: through JSON and back, as the change reaches ShopWired.
        $sent = \json_decode(\json_encode($data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        Assert::isArray($sent);
        $filters = $sent['filters'] ?? $this->product->filters;
        $fields = $sent['customFields'] ?? $this->product->fields;
        Assert::isArray($filters);
        Assert::isArray($fields);

        /**
         * @var Filters $filters
         * @var Fields $fields
         */
        $this->product = new ShopProduct($filters, $fields);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    private function payload(array $query): array
    {
        $embeds = \is_string($query['embed'] ?? null) ? \explode(',', $query['embed']) : [];
        $product = [
            'id' => self::PRODUCT_ID,
            'sku' => 'EXIT-1',
            'gtin' => null,
            'title' => 'Fire exit sign',
            'description' => null,
            'slug' => 'fire-exit-sign',
            'url' => 'https://example.com/fire-exit-sign',
            'price' => 49.99,
            'costPrice' => null,
            'salePrice' => null,
            'comparePrice' => null,
            'stock' => 5,
            'sortOrder' => null,
            'active' => true,
            'vatExclusive' => false,
            'vatRelief' => false,
            'weight' => null,
            'metaTitle' => null,
            'metaDescription' => null,
            'createdAt' => 'Thu, 01 Oct 2026 09:00:00 +0000',
            'updatedAt' => 'Thu, 01 Oct 2026 09:00:00 +0000',
            'variations' => [],
            'images' => [],
            'categories' => [],
            ...(\in_array('filters', $embeds, true) ? ['filters' => $this->product->filters] : []),
            ...(\in_array('custom_fields', $embeds, true) ? ['customFields' => $this->product->fields] : []),
        ];

        return \is_string($query['fields'] ?? null)
            ? \array_intersect_key($product, \array_flip(\explode(',', $query['fields'])))
            : $product;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function answer(array $body): Response
    {
        return new Response(new PsrResponse(200, [], \json_encode($body, JSON_THROW_ON_ERROR)));
    }
}
