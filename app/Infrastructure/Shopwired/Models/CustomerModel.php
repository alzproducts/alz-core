<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Models;

use App\Domain\Customer\ValueObjects\Customer;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Shopwired\Mappers\CustomerModelMapper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property string $id
 * @property int $external_id
 * @property string $email
 * @property string $first_name
 * @property string $last_name
 * @property string|null $company_name
 * @property bool $is_trade
 * @property bool $is_active
 * @property bool|null $is_credit_enabled
 * @property string|null $phone
 * @property string|null $mobile_phone
 * @property bool $accepts_marketing
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $address_line3
 * @property string|null $city
 * @property string|null $province
 * @property string|null $postcode
 * @property string|null $notes
 * @property array<string, mixed>|null $custom_fields
 * @property CarbonImmutable $shopwired_created_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 *
 * @implements EloquentDomainMappableInterface<Customer>
 */
final class CustomerModel extends Model implements EloquentDomainMappableInterface
{
    use HasUuids;

    protected $table = 'shopwired.customers';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'is_trade' => 'boolean',
            'is_active' => 'boolean',
            'is_credit_enabled' => 'boolean',
            'accepts_marketing' => 'boolean',
            'custom_fields' => 'array',
            'shopwired_created_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function toDomain(): Customer
    {
        return CustomerModelMapper::fromModel($this);
    }

    /**
     * @param Customer $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array
    {
        return CustomerModelMapper::toModelAttributes($entity);
    }
}
