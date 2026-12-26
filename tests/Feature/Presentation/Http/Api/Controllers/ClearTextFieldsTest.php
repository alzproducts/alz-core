<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Api\Controllers;

use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CategoryClientInterface;
use App\Application\Contracts\Shopwired\CategoryUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductFieldUpdateClientInterface;
use App\Infrastructure\Shopwired\Clients\BrandUpdateClient;
use App\Infrastructure\Shopwired\Clients\CategoryUpdateClient;
use App\Infrastructure\Shopwired\Clients\ProductFieldUpdateClient;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;
use App\Presentation\Http\Api\DTOs\UpdateBrandFieldsRequestDTO;
use App\Presentation\Http\Api\DTOs\UpdateCategoryFieldsRequestDTO;
use App\Presentation\Http\Api\DTOs\UpdateProductFieldsRequestDTO;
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
    }
}
