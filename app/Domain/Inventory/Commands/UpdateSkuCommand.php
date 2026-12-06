<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Commands;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Domain\Inventory\Enums\SkuUpdateType;
use Webmozart\Assert\Assert;

final readonly class UpdateSkuCommand
{
    public function __construct(
        public string $oldSku,
        public ?Sku $newSku,
        public SkuUpdateType $type,
        public SkuUpdateReason $reason,
    ) {
        Assert::notEmpty(\mb_trim($oldSku), 'oldSku cannot be empty');

        if ($type === SkuUpdateType::Provided) {
            Assert::notNull($newSku, 'newSku is required when type is Provided');
        }
    }

    public static function provided(
        string $oldSku,
        Sku $newSku,
        SkuUpdateReason $reason,
    ): self {
        return new self($oldSku, $newSku, SkuUpdateType::Provided, $reason);
    }

    public static function generated(
        string $oldSku,
        SkuUpdateReason $reason,
    ): self {
        return new self($oldSku, null, SkuUpdateType::Generated, $reason);
    }

    /**
     * @throws InvalidSkuException
     */
    public function getProvidedSku(): Sku
    {
        if ($this->newSku === null) {
            throw InvalidSkuException::missingForProvidedType();
        }

        return $this->newSku;
    }
}
