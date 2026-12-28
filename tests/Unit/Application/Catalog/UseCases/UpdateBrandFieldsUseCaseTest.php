<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Catalog\UseCases;

use App\Application\Catalog\UseCases\RefreshBrandViewUseCase;
use App\Application\Catalog\UseCases\UpdateBrandFieldsUseCase;
use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandRepositoryInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Domain\Catalog\Brand\ValueObjects\Brand;
use App\Domain\Catalog\Brand\ValueObjects\BrandFieldUpdate;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\UnsupportedFieldException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Mockery;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tests\TestCase;

#[CoversClass(UpdateBrandFieldsUseCase::class)]
final class UpdateBrandFieldsUseCaseTest extends TestCase
{
    private BrandUpdateClientInterface&MockInterface $fieldUpdateClient;

    private BrandClientInterface&MockInterface $client;

    private BrandRepositoryInterface&MockInterface $repository;

    private LoggerInterface&MockInterface $logger;

    private UpdateBrandFieldsUseCase $useCase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fieldUpdateClient = Mockery::mock(BrandUpdateClientInterface::class);
        $this->client = Mockery::mock(BrandClientInterface::class);
        $this->client->shouldReceive('getBrandById')->andReturn(self::makeBrand())->byDefault();
        $this->repository = Mockery::mock(BrandRepositoryInterface::class);
        $this->repository->shouldReceive('save')->byDefault();
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->shouldReceive('info')->byDefault();

        $this->useCase = new UpdateBrandFieldsUseCase(
            $this->fieldUpdateClient,
            new RefreshBrandViewUseCase($this->client, $this->repository, new NullLogger()),
            $this->logger,
        );
    }

    #[Test]
    public function maps_all_four_fields_and_delegates_to_client(): void
    {
        $brandId = IntId::from(7);

        $this->fieldUpdateClient
            ->shouldReceive('update')
            ->once()
            ->withArgs(static function (int $id, BrandFieldUpdate ...$updates) {
                if ($id !== 7 || \count($updates) !== 4) {
                    return false;
                }

                $byField = [];
                foreach ($updates as $update) {
                    $byField[$update->field->name] = $update->value;
                }

                return $byField === [
                    'Title' => 'Acme',
                    'Description' => 'A great brand',
                    'MetaTitle' => 'SEO Title',
                    'MetaDescription' => 'SEO Description',
                ];
            });

        $this->useCase->execute($brandId, [
            'title' => 'Acme',
            'description' => 'A great brand',
            'meta_title' => 'SEO Title',
            'meta_description' => 'SEO Description',
        ]);
    }

    #[Test]
    public function throws_unsupported_field_exception_on_unknown_field(): void
    {
        $brandId = IntId::from(7);

        $this->fieldUpdateClient->shouldNotReceive('update');
        $this->client->shouldNotReceive('getBrandById');

        $this->expectException(UnsupportedFieldException::class);

        $this->useCase->execute($brandId, ['unknown' => 'val']);
    }

    #[Test]
    public function refreshes_the_brand_after_the_update(): void
    {
        $brand = self::makeBrand();

        $this->fieldUpdateClient->expects('update')->globally()->ordered();
        $this->client->expects('getBrandById')->with(7)->andReturn($brand)->globally()->ordered();
        $this->repository->expects('save')->with($brand)->globally()->ordered();

        $this->useCase->execute(IntId::from(7), ['title' => 'New title']);
    }

    #[Test]
    public function does_not_refresh_when_the_update_fails(): void
    {
        $this->fieldUpdateClient->expects('update')
            ->andThrow(new ResourceNotAvailableException('ShopWired', 'Brand', 7));
        $this->client->shouldNotReceive('getBrandById');
        $this->repository->shouldNotReceive('save');

        $this->expectException(ResourceNotAvailableException::class);

        $this->useCase->execute(IntId::from(7), ['title' => 'New title']);
    }

    private static function makeBrand(): Brand
    {
        return new Brand(
            id: 7,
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
