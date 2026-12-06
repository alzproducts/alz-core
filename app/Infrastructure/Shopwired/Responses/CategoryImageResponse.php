<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Category\ValueObjects\CategoryImage as DomainCategoryImage;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Spatie\LaravelData\Data;
use Webmozart\Assert\Assert;

final class CategoryImageResponse extends Data implements DomainConvertibleInterface
{
    public function __construct(
        public readonly ?string $url,
    ) {}

    public function toDomain(): DomainCategoryImage
    {
        Assert::notNull($this->url, 'toDomain() must not be called when url is null');

        return new DomainCategoryImage(
            url: $this->url,
        );
    }
}
