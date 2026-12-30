<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Application\Catalog\DTOs\ProductImageFileDetailsDTO;
use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use LogicException;
use Override;

/**
 * One ShopWired product, behaving as a test on the live shop found: an added image goes last and serves a placeholder at first,
 * and a deleted one stays listed for minutes.
 */
final class InMemoryShopwired implements ProductImageClientInterface
{
    public const int PRODUCT_ID = 12;

    private const int PLACEHOLDER_SECONDS = 10;

    private const int DELETED_STILL_LISTED_SECONDS = 180;

    /** A size that no shop copy has. */
    private const string OTHER_FILE = '333x333';

    /** @var array<int, ShopPicture> by image ID, deleted ones included */
    private array $pictures = [];

    public function __construct(
        private readonly RunFaults $faults,
        private readonly SimulatedClock $clock,
    ) {}

    /**
     * @return int the ID of an image that did not come from an upload
     */
    public function addByStaff(): int
    {
        return $this->put(null)->id;
    }

    public function picture(int $id): ?ShopPicture
    {
        return $this->pictures[$id] ?? null;
    }

    /**
     * @return list<ShopCopy> every copy that was ever added, once for each time
     */
    public function addedCopies(): array
    {
        return self::copiesOf($this->pictures);
    }

    /**
     * @return list<ShopCopy> the copies that customers see now
     */
    public function shownCopies(): array
    {
        return self::copiesOf(\array_filter($this->pictures, static fn(ShopPicture $picture): bool => $picture->deletedAt === null));
    }

    public function product(int $id): Product
    {
        return $this->faults->during(UploadCall::ReadProduct, fn(): Product => $id === self::PRODUCT_ID
            ? $this->liveProduct()
            : throw new ResourceNotAvailableException('ShopWired', 'product', $id));
    }

    #[Override]
    public function add(IntId $productId, string $sourceUrl): ProductImage
    {
        return $this->faults->during(UploadCall::AddImage, fn(): ProductImage => $this->put(ShopCopy::behind($sourceUrl))->toProductImage());
    }

    #[Override]
    public function update(IntId $productId, ProductImage $image): void
    {
        $this->faults->during(UploadCall::UpdateImage, function () use ($image): void {
            $picture = $this->pictures[$image->id] ?? null;
            if ($picture === null || $picture->deletedAt !== null) {
                throw new ResourceNotAvailableException('ShopWired', 'image', $image->id);
            }

            $picture->moveTo($image->sortOrder);
        });
    }

    #[Override]
    public function delete(IntId $productId, int $imageId): void
    {
        $this->faults->during(UploadCall::DeleteImage, function () use ($imageId): void {
            ($this->pictures[$imageId] ?? null)?->delete($this->clock->now);
        });
    }

    #[Override]
    public function linkVariation(IntId $productId, IntId $variationId, int $position): void
    {
        throw new LogicException('The product has no variations');
    }

    #[Override]
    public function download(ProductImage $image): string
    {
        return $this->faults->during(UploadCall::DownloadImage, function () use ($image): string {
            $picture = $this->pictures[$image->id] ?? throw new ResourceNotAvailableException('ShopWired', 'image', $image->id);
            $isPlaceholder = $this->clock->now - $picture->addedAt < self::PLACEHOLDER_SECONDS;

            return $picture->copy === null || $isPlaceholder ? self::OTHER_FILE : "{$picture->copy->width}x{$picture->copy->height}";
        });
    }

    public static function inspect(string $contents): ProductImageFileDetailsDTO
    {
        [$width, $height] = \explode('x', $contents) + ['', ''];

        return new ProductImageFileDetailsDTO(ProductImageMasterFormat::Jpeg, (int) $width, (int) $height, \mb_strlen($contents));
    }

    private function put(?ShopCopy $copy): ShopPicture
    {
        $id = \count($this->pictures) + 1;
        $last = \array_reduce($this->pictures, static fn(int $highest, ShopPicture $picture): int => \max($highest, $picture->position), -1);

        return $this->pictures[$id] = new ShopPicture($id, $copy, $this->clock->now, $last + 1);
    }

    /**
     * @param array<int, ShopPicture> $pictures
     *
     * @return list<ShopCopy>
     */
    private static function copiesOf(array $pictures): array
    {
        return \array_values(\array_filter(
            \array_map(static fn(ShopPicture $picture): ?ShopCopy => $picture->copy, $pictures),
            static fn(?ShopCopy $copy): bool => $copy !== null,
        ));
    }

    /**
     * @return list<ProductImage>
     */
    private function listing(): array
    {
        $listed = \array_filter(
            $this->pictures,
            fn(ShopPicture $picture): bool => $picture->deletedAt === null
                || $this->clock->now - $picture->deletedAt < self::DELETED_STILL_LISTED_SECONDS,
        );
        \usort($listed, static fn(ShopPicture $a, ShopPicture $b): int => $a->position <=> $b->position);

        return \array_map(static fn(ShopPicture $picture): ProductImage => $picture->toProductImage(), $listed);
    }

    private function liveProduct(): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: 'SIGN-1',
            gtin: null,
            title: 'Fire exit sign',
            description: null,
            slug: 'fire-exit-sign',
            url: 'https://example.com/fire-exit-sign',
            price: 49.99,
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
            variations: [],
            images: $this->listing(),
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
    }
}
