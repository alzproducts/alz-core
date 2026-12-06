<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Clients;

use App\Application\Contracts\Shopwired\BrandClientInterface;
use App\Application\Contracts\Shopwired\BrandUpdateClientInterface;
use App\Domain\Catalog\Brand\Enums\BrandUpdatableField;
use App\Domain\Catalog\Brand\ValueObjects\BrandFieldUpdate;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Infrastructure\Shopwired\Clients\Traits\MergesCustomFieldsTrait;
use App\Infrastructure\Shopwired\Contracts\ShopwiredTransportInterface;

final readonly class BrandUpdateClient implements BrandUpdateClientInterface
{
    use MergesCustomFieldsTrait;

    private const string ENDPOINT = 'brands';

    public function __construct(
        private ShopwiredTransportInterface $transport,
        private BrandClientInterface $brandClient,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function update(int $brandId, BrandFieldUpdate ...$updates): void
    {
        if ($updates === []) {
            return;
        }

        $payload = [];
        foreach ($updates as $update) {
            $payload[self::mapField($update->field)] = $update->value;
        }

        $this->transport->put(self::ENDPOINT . '/' . $brandId, $payload);
    }

    /**
     * {@inheritDoc}
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function updateCustomFields(int $brandId, array $customFields): void
    {
        $brand = $this->brandClient->getBrandById($brandId);
        $mergedFields = self::mergeCustomFields($brand->customFields, $customFields);

        $this->transport->put(
            self::ENDPOINT . '/' . $brandId,
            ['customFields' => $mergedFields],
        );
    }

    private static function mapField(BrandUpdatableField $field): string
    {
        return match ($field) {
            BrandUpdatableField::Title => 'title',
            BrandUpdatableField::Description => 'description',
            BrandUpdatableField::MetaTitle => 'metaTitle',
            BrandUpdatableField::MetaDescription => 'metaDescription',
        };
    }
}
