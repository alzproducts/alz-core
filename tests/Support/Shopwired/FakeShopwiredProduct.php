<?php

declare(strict_types=1);

namespace Tests\Support\Shopwired;

use App\Application\Shopwired\Services\ProductSyncService;
use App\Infrastructure\Shopwired\ShopwiredRateLimiter;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use LogicException;
use Tests\Support\Storage\InMemoryS3Bucket;

/**
 * One ShopWired product behind the HTTP client, with images that behave as ShopWired's did in a live test.
 */
final class FakeShopwiredProduct
{
    private const string API = 'https://api.ecommerceapi.uk/v1/products/';

    /** @var array<int, array{description: string, sortOrder: int}> image ID => fields, in the order ShopWired lists them */
    public array $images = [];

    /** @var array<int, int|null> variation ID => one-based image position */
    public array $variations = [];

    /** @var list<string> each API call that changes something, as "METHOD path" after the product */
    public array $writes = [];

    /** @var list<string> each API call that only reads */
    public array $reads = [];

    /** @var (Closure(self, string, Closure(): PromiseInterface): PromiseInterface)|null Gets each write as "METHOD path" and the way to carry it out */
    public ?Closure $onWrite = null;

    public bool $isActive = true;

    /** Images that are deleted but still listed. */
    public bool $listsDeletedImages = false;

    /** An image that is added but not listed yet. */
    public ?int $unlistedImageId = null;

    /** @var list<int> ID of each image whose file was asked for */
    public array $downloads = [];

    /** @var (Closure(int): void)|null Gets the image ID before its file is served */
    public ?Closure $onDownload = null;

    /** ShopWired's image host answers this for a file it does not have. */
    public int $noFileStatus = 403;

    /** @var array<int, string> image ID => file bytes */
    private array $files = [];

    /** @var array<int, array{description: string, sortOrder: int}> */
    private array $deleted = [];

    public function __construct(
        private readonly Factory $http,
        private readonly InMemoryS3Bucket $bucket,
        private readonly int $productId,
        private int $nextImageId,
    ) {}

    public static function install(InMemoryS3Bucket $bucket, int $productId, int $nextImageId): self
    {
        $http = \app(Factory::class);
        $fake = new self($http, $bucket, $productId, $nextImageId);
        $http->fake($fake->answer(...));
        $http->preventStrayRequests();
        \app()->instance(ShopwiredRateLimiter::class, ScriptedLimiterRedis::limiter());
        \config(['shopwired.api_key' => 'test-key', 'shopwired.api_secret' => 'test-secret', 'shopwired.base_url' => null]);

        return $fake;
    }

    public static function url(int $imageId): string
    {
        return "https://cdn.ecommercedns.uk/{$imageId}.jpg";
    }

    public function holdFile(int $imageId, string $contents): void
    {
        $this->files[$imageId] = $contents;
    }

    /** Lists the image as if it was added in ShopWired itself, then syncs the product. */
    public function addDirectly(int $imageId): void
    {
        $this->images[$imageId] = ['description' => '', 'sortOrder' => \count($this->images)];
        $this->syncProduct();
    }

    public function syncProduct(): void
    {
        \app(ProductSyncService::class)->refreshById($this->productId);
    }

    /** @return array<int, int> image ID => position */
    public function positions(): array
    {
        $positions = \array_column($this->images, 'sortOrder');
        $byId = \array_combine(\array_keys($this->images), $positions);
        \asort($byId);

        return $byId;
    }

    public function addedImages(): int
    {
        return \count(\array_filter($this->writes, static fn(string $write): bool => $write === 'POST images'));
    }

    /** Carries out the call, then loses its answer. */
    public static function loseAnswer(Closure $carryOut): PromiseInterface
    {
        $carryOut();

        return Factory::failedConnection('timed out')(new Request(new \GuzzleHttp\Psr7\Request('POST', '/')));
    }

    /** Null leaves a request to another host to the test's other fakes. */
    private function answer(Request $request): ?PromiseInterface
    {
        if (\str_starts_with($request->url(), 'https://cdn.ecommercedns.uk/')) {
            return $this->serve((int) \basename($request->url(), '.jpg'));
        }

        if (! \str_starts_with($request->url(), self::API)) {
            return null;
        }

        $path = \explode('?', \mb_substr($request->url(), \mb_strlen(self::API . $this->productId)))[0];
        $call = "{$request->method()} " . \mb_ltrim($path, '/');

        if ($call === 'GET ') {
            $this->reads[] = $call;

            return $this->http->response($this->product());
        }

        $this->writes[] = $call;
        $carryOut = fn(): PromiseInterface => $this->write($request, $call);

        return $this->onWrite === null ? $carryOut() : ($this->onWrite)($this, $call, $carryOut);
    }

    private function serve(int $imageId): PromiseInterface
    {
        $this->downloads[] = $imageId;
        ($this->onDownload ?? static fn(): null => null)($imageId);

        return isset($this->files[$imageId]) ? $this->http->response($this->files[$imageId]) : $this->http->response('no file', $this->noFileStatus);
    }

    private function write(Request $request, string $call): PromiseInterface
    {
        [$verb, $kind, $id] = [...\explode('/', \str_replace(' ', '/', $call)), 0];
        $id = (int) $id;

        return match ("{$verb} {$kind}") {
            'POST images' => $this->add($request['image']),
            'PUT images' => $this->update($id, $request->data()),
            'DELETE images' => $this->delete($id),
            'PUT variations' => $this->link($id, $request['image']),
            default => throw new LogicException("{$call} is not faked."),
        };
    }

    private function add(string $source): PromiseInterface
    {
        \parse_str((string) \parse_url($source, \PHP_URL_QUERY), $query);
        $key = \mb_substr((string) \parse_url($source, \PHP_URL_PATH), \mb_strlen('/test-bucket/'));

        if (! isset($query['X-Amz-Signature'], $this->bucket->objects[$key])) {
            throw new LogicException("{$source} is not a signed link to a stored file.");
        }

        $id = $this->nextImageId++;
        $this->files[$id] = $this->bucket->objects[$key];
        $this->images[$id] = ['description' => '', 'sortOrder' => $this->images === [] ? 0 : \max(\array_column($this->images, 'sortOrder')) + 1];

        return $this->http->response($this->image($id, $this->images[$id]), 201);
    }

    /** @param array<string, mixed> $fields */
    private function update(int $id, array $fields): PromiseInterface
    {
        if (! isset($this->images[$id])) {
            return $this->http->response(['message' => 'Not found'], 404);
        }

        $this->images[$id] = [...$this->images[$id], ...\array_intersect_key($fields, $this->images[$id])];
        \uasort($this->images, static fn(array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

        return $this->http->response($this->image($id, $this->images[$id]));
    }

    private function delete(int $id): PromiseInterface
    {
        if (! isset($this->images[$id])) {
            return $this->http->response(['message' => 'Not found'], 404);
        }

        $this->deleted[$id] = $this->images[$id];
        unset($this->images[$id]);

        return $this->http->response(null, 204);
    }

    private function link(int $variationId, int $position): PromiseInterface
    {
        $this->variations[$variationId] = $position;

        return $this->http->response(['id' => $variationId, 'image' => $position]);
    }

    /** @return array<string, mixed> */
    private function product(): array
    {
        $listed = $this->listsDeletedImages ? $this->images + $this->deleted : $this->images;
        unset($listed[$this->unlistedImageId ?? 0]);
        \uasort($listed, static fn(array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

        return [
            'id' => $this->productId, 'sku' => 'UPLOAD-P1', 'gtin' => null, 'title' => 'Upload product', 'description' => null,
            'slug' => 'upload-p1', 'url' => '/upload-p1', 'price' => 10, 'costPrice' => null, 'salePrice' => null, 'comparePrice' => null,
            'stock' => 0, 'sortOrder' => null, 'active' => $this->isActive, 'vatExclusive' => false, 'vatRelief' => false, 'weight' => null,
            'metaTitle' => null, 'metaDescription' => null, 'createdAt' => '2026-12-01T09:00:00+00:00', 'updatedAt' => '2026-12-01T09:00:00+00:00',
            'categories' => [], 'filters' => [], 'customFields' => [],
            'images' => \array_map($this->image(...), \array_keys($listed), $listed),
            'variations' => \array_map(static fn(int $id, ?int $image): array => [
                'id' => $id, 'sku' => "UPLOAD-V{$id}", 'price' => null, 'costPrice' => null, 'salePrice' => null, 'stock' => 0,
                'weight' => null, 'gtin' => null, 'mpn' => null, 'image' => $image, 'values' => [],
            ], \array_keys($this->variations), $this->variations),
        ];
    }

    /**
     * @param array{description: string, sortOrder: int} $fields
     *
     * @return array{id: int, url: string, description: string, sortOrder: int}
     */
    private function image(int $id, array $fields): array
    {
        return ['id' => $id, 'url' => self::url($id), ...$fields];
    }
}
