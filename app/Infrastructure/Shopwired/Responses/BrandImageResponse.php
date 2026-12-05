<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Brand\ValueObjects\BrandImage as DomainBrandImage;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use Spatie\LaravelData\Data;
use Webmozart\Assert\Assert;

final class BrandImageResponse extends Data implements DomainConvertibleInterface
{
    public function __construct(
        public readonly ?string $url,
    ) {}

    public function toDomain(): DomainBrandImage
    {
        Assert::notNull($this->url, 'toDomain() must not be called when url is null');

        return new DomainBrandImage(
            url: $this->url,
        );
    }
}
