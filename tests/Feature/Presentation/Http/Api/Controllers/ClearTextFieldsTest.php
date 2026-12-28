<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\Brand\ValueObjects\Brand;
use App\Domain\Catalog\Category\ValueObjects\Category;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Infrastructure\Shopwired\Clients\BrandUpdateClient;
use App\Infrastructure\Shopwired\Clients\CategoryUpdateClient;
use App\Infrastructure\Shopwired\Clients\ProductFieldUpdateClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Presentation\Http\Api\DTOs\UpdateBrandFieldsRequestDTO;
use App\Presentation\Http\Api\DTOs\UpdateCategoryFieldsRequestDTO;
use App\Presentation\Http\Api\DTOs\UpdateProductFieldsRequestDTO;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AuthenticatesAsApprovedUser;
use Tests\TestCase;

#[CoversClass(UpdateProductFieldsRequestDTO::class)]
#[CoversClass(UpdateCategoryFieldsRequestDTO::class)]
#[CoversClass(UpdateBrandFieldsRequestDTO::class)]
final class ClearTextFieldsTest extends TestCase
{
    use AuthenticatesAsApprovedUser;

    private ShopwiredTransportInterface&MockInterface $transport;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The update controllers also build ShopWired-backed sync use cases these tests never call.
        \config([
            'shopwired.api_key' => 'verify-placeholder',
            'shopwired.api_secret' => 'verify-placeholder',
        ]);

        $this->transport = Mockery::mock(ShopwiredTransportInterface::class);
        $this->app->instance(ProductFieldUpdateClientInterface::class, new ProductFieldUpdateClient($this->transport));
        $this->app->instance(
            CategoryUpdateClientInterface::class,
            new CategoryUpdateClient($this->transport, Mockery::mock(CategoryClientInterface::class)),
        );
        $this->app->instance(
            BrandUpdateClientInterface::class,
            new BrandUpdateClient($this->transport, Mockery::mock(BrandClientInterface::class)),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function clearableFields(): iterable
    {
        foreach (['products', 'categories', 'brands'] as $resource) {
            yield "{$resource} meta_title" => [$resource, 'meta_title', 'metaTitle'];
            yield "{$resource} meta_description" => [$resource, 'meta_description', 'metaDescription'];
            yield "{$resource} description" => [$resource, 'description', 'description'];
        }

        yield 'categories description2' => ['categories', 'description2', 'description2'];
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function blankTitles(): iterable
    {
        foreach (['products', 'categories', 'brands'] as $resource) {
            yield "{$resource} blank" => [$resource, ''];
            yield "{$resource} null" => [$resource, null];
        }
    }

    #[Test]
    #[DataProvider('clearableFields')]
    public function blank_text_field_is_sent_to_shopwired_as_empty(string $resource, string $field, string $shopwiredField): void
    {
        $this->expectSentToShopwired($resource, [$shopwiredField => '']);

        $this->asApprovedUser()->putJson("/api/{$resource}/42", ['fields' => [$field => '']])->assertNoContent();
    }

    #[Test]
    #[DataProvider('clearableFields')]
    public function null_text_field_is_sent_to_shopwired_as_empty(string $resource, string $field, string $shopwiredField): void
    {
        $this->expectSentToShopwired($resource, [$shopwiredField => '']);

        $this->asApprovedUser()->putJson("/api/{$resource}/42", ['fields' => [$field => null]])->assertNoContent();
    }

    #[Test]
    #[DataProvider('blankTitles')]
    public function blank_title_is_refused(string $resource, ?string $title): void
    {
        $this->transport->shouldNotReceive('put');

        $this->asApprovedUser()->putJson("/api/{$resource}/42", ['fields' => ['title' => $title]])
            ->assertUnprocessable()
            ->assertJsonPath('error.type', 'validation_error');
    }

    #[Test]
    public function blank_field_does_not_block_other_changes(): void
    {
        $this->expectSentToShopwired('products', ['metaTitle' => '', 'description' => 'New text']);

        $this->asApprovedUser()
            ->putJson('/api/products/42', ['fields' => ['meta_title' => '', 'description' => 'New text']])
            ->assertNoContent();
    }

    /**
     * @param array<string, string> $body
     */
    private function expectSentToShopwired(string $resource, array $body): void
    {
        $this->transport->expects('put')
            ->withArgs(static fn(string $endpoint, array $sent): bool => $endpoint === "{$resource}/42" && $sent === $body)
            ->andReturn(new Response(new PsrResponse(200)));

        $this->expectRefreshed($resource);
    }

    private function expectRefreshed(string $resource): void
    {
        [$client, $read, $repository, $row] = match ($resource) {
            'products' => [ProductClientInterface::class, 'getProductById', ProductRepositoryInterface::class, self::makeProduct()],
            'categories' => [CategoryClientInterface::class, 'getCategoryById', CategoryRepositoryInterface::class, self::makeCategory()],
            'brands' => [BrandClientInterface::class, 'getBrandById', BrandRepositoryInterface::class, self::makeBrand()],
        };

        $this->mock($client)->expects($read)->with(42)->andReturn($row);
        $this->mock($repository)->expects('save')->with($row);
    }

    private static function makeProduct(): Product
    {
        return new Product(
            id: 42,
            sku: 'TEST-42',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test-product',
            price: 9.99,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: null,
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
        );
    }

    private static function makeCategory(): Category
    {
        return new Category(
            id: 42,
            createdAt: new DateTimeImmutable('2024-01-01'),
            title: 'Test Category',
            description: null,
            description2: null,
            slug: 'test-category',
            url: 'https://example.com/category/test-category',
            active: true,
            featured: false,
            tradeOnly: false,
            sortOrder: 0,
            metaTitle: null,
            metaDescription: null,
            metaKeywords: null,
            metaNoIndex: false,
        );
    }

    private static function makeBrand(): Brand
    {
        return new Brand(
            id: 42,
            createdAt: new DateTimeImmutable('2024-01-01'),
            title: 'Test Brand',
            description: null,
            slug: 'test-brand',
            url: 'https://example.com/brand/test-brand',
            active: true,
            featured: false,
            sortOrder: 0,
            metaTitle: null,
            metaKeywords: null,
            metaDescription: null,
        );
    }
}
