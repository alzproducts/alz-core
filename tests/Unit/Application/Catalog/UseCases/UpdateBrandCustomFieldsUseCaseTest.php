<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\RefreshBrandViewUseCase;
use App\Application\Catalog\UseCases\UpdateBrandCustomFieldsUseCase;
use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Application\Contracts\Shopwired\CustomFieldValueFactoryInterface;
use App\Domain\Catalog\Brand\ValueObjects\Brand;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(UpdateBrandCustomFieldsUseCase::class)]
final class UpdateBrandCustomFieldsUseCaseTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const int BRAND_ID = 42;

    private const array RAW_FIELDS = ['colour' => 'Blue'];

    private BrandUpdateClientInterface&MockInterface $updateClient;

    private BrandClientInterface&MockInterface $client;

    private BrandRepositoryInterface&MockInterface $repository;

    private UpdateBrandCustomFieldsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $valueFactory = Mockery::mock(CustomFieldValueFactoryInterface::class);
        $valueFactory->shouldReceive('fromRawFields')->with(self::RAW_FIELDS)->andReturn(CustomFieldValueList::empty());
        $this->updateClient = Mockery::mock(BrandUpdateClientInterface::class);
        $this->client = Mockery::mock(BrandClientInterface::class);
        $this->repository = Mockery::mock(BrandRepositoryInterface::class);

        $this->useCase = new UpdateBrandCustomFieldsUseCase(
            $valueFactory,
            $this->updateClient,
            new RefreshBrandViewUseCase($this->client, $this->repository, new NullLogger()),
            new NullLogger(),
        );
    }

    #[Test]
    public function refreshes_the_brand_after_the_update(): void
    {
        $brand = self::makeBrand();

        $this->updateClient->expects('updateCustomFields')->with(self::BRAND_ID, self::RAW_FIELDS)->globally()->ordered();
        $this->client->expects('getBrandById')->with(self::BRAND_ID)->andReturn($brand)->globally()->ordered();
        $this->repository->expects('save')->with($brand)->globally()->ordered();

        $this->useCase->execute(IntId::from(self::BRAND_ID), self::RAW_FIELDS);
    }

    #[Test]
    public function does_not_refresh_the_brand_when_the_update_fails(): void
    {
        $this->updateClient->expects('updateCustomFields')
            ->andThrow(new ResourceNotAvailableException('ShopWired', 'Brand', self::BRAND_ID));
        $this->client->shouldNotReceive('getBrandById');
        $this->repository->shouldNotReceive('save');

        $this->expectException(ResourceNotAvailableException::class);

        $this->useCase->execute(IntId::from(self::BRAND_ID), self::RAW_FIELDS);
    }

    private static function makeBrand(): Brand
    {
        return new Brand(
            id: self::BRAND_ID,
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
