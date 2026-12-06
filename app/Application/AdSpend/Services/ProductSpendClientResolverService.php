<?php

declare(strict_types=1);

namespace App\Application\AdSpend\Services;

use App\Application\Contracts\AdSpend\ProductSpendClientInterface;
use App\Application\Conversion\Enums\AdPlatform;
use Webmozart\Assert\Assert;

final readonly class ProductSpendClientResolverService
{
    /**
     * @param list<ProductSpendClientInterface> $clients one per ad platform whose credentials are set
     */
    public function __construct(private array $clients) {}

    /**
     * @return list<AdPlatform>
     */
    public function platforms(): array
    {
        return \array_map(static fn(ProductSpendClientInterface $client): AdPlatform => $client->platform(), $this->clients);
    }

    public function clientFor(AdPlatform $platform): ProductSpendClientInterface
    {
        $client = \array_find(
            $this->clients,
            static fn(ProductSpendClientInterface $candidate): bool => $candidate->platform() === $platform,
        );

        Assert::notNull($client, 'No product spend client is registered for the requested ad platform');

        return $client;
    }
}
