<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

use Closure;
use Error;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use InvalidArgumentException;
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

    public const string URL = 'https://shopwired.test/v1';

    private const string PATH = '/v1/products/' . self::PRODUCT_ID;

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

    public function answer(Request $request): PromiseInterface
    {
        try {
            return $this->reply($request);
        } catch (InvalidArgumentException $mistake) {
            // intentional: the transport reports any Exception as "service unavailable", which would hide a wrong request.
            throw new Error($mistake->getMessage(), previous: $mistake);
        }
    }

    private function reply(Request $request): PromiseInterface
    {
        Assert::same(\parse_url($request->url(), PHP_URL_PATH), self::PATH);

        if ($request->method() === 'GET') {
            \parse_str((string) \parse_url($request->url(), PHP_URL_QUERY), $query);

            return $this->read($query);
        }

        Assert::same($request->method(), 'PUT');

        return $this->write($request->body());
    }

    /**
     * @param array<int|string, mixed> $query
     */
    private function read(array $query): PromiseInterface
    {
        if ($this->fault === UpdateFault::ReadFails) {
            return Factory::response(status: 503);
        }

        $answer = Factory::response($this->payload($query));
        $interruption = $this->afterNextRead;
        $this->afterNextRead = null;

        if ($interruption !== null) {
            $interruption();
        }

        return $answer;
    }

    private function write(string $body): PromiseInterface
    {
        if ($this->fault === UpdateFault::WriteRefused) {
            return Factory::response(['message' => 'Refused'], 422);
        }

        if ($this->fault !== UpdateFault::WriteNotSaved) {
            $this->save($body);
        }

        return match ($this->fault) {
            UpdateFault::WriteNotSaved, UpdateFault::AnswerLost => throw new ConnectionException('No answer'),
            default => Factory::response($this->payload([])),
        };
    }

    private function save(string $body): void
    {
        $sent = \json_decode($body, true, flags: JSON_THROW_ON_ERROR);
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
     * @param array<int|string, mixed> $query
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
}
