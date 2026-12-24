<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;

/**
 * The calls one attempt at a SKU can make, each at most once.
 */
enum VendorCall: string
{
    case NewItemNumber = 'Linnworks new item number';

    case AddItem = 'Linnworks add';

    case ReadItem = 'Linnworks read-back';

    case LinkSupplier = 'Linnworks supplier';

    case AddProperty = 'Linnworks extended property';

    case AddImage = 'Linnworks image';

    case DeleteItem = 'Linnworks delete';

    case SaveSku = 'ShopWired save';

    case ReadProduct = 'ShopWired read-back';

    /**
     * @return non-empty-list<CallFault>
     */
    public function possibleFaults(): array
    {
        return match ($this) {
            // intentional: a call whose answer was lost is sent again, so any refusal can follow a change that was saved.
            self::AddItem, self::LinkSupplier, self::AddProperty, self::AddImage, self::DeleteItem => [
                CallFault::Refused, CallFault::RefusedAlthoughSaved, CallFault::LoginExpired, CallFault::LoginExpiredAlthoughSaved,
                CallFault::NotFound, CallFault::NotFoundAlthoughSaved, CallFault::UnreadableAnswer, CallFault::NotSaved, CallFault::AnswerLost,
            ],
            self::NewItemNumber, self::ReadProduct => [
                CallFault::Refused, CallFault::LoginExpired, CallFault::NotFound, CallFault::UnreadableAnswer, CallFault::NotSaved,
            ],
            // intentional: "not found" is Linnworks's true answer about an item it never added, so it is no fault here.
            self::ReadItem => [CallFault::Refused, CallFault::LoginExpired, CallFault::UnreadableAnswer, CallFault::NotSaved],
            // intentional: a refusal after a saved try is left out, since COR-531's change skipped reading back after a refusal.
            self::SaveSku => [
                CallFault::Refused, CallFault::LoginExpired, CallFault::NotFound, CallFault::NotSaved, CallFault::AnswerLost,
                CallFault::StaffSkuSaved,
            ],
        };
    }

    public function failure(CallFault $fault): AbstractApiException
    {
        return match ($fault) {
            CallFault::Refused, CallFault::RefusedAlthoughSaved => new InvalidApiRequestException($this->value),
            CallFault::LoginExpired, CallFault::LoginExpiredAlthoughSaved => new AuthenticationExpiredException($this->value),
            CallFault::NotFound, CallFault::NotFoundAlthoughSaved => $this->isToShopwired()
                ? new ResourceNotAvailableException($this->value, 'product', 'missing')
                : new ResourceNotFoundException($this->value, 'stock item', 'missing'),
            CallFault::UnreadableAnswer => new InvalidApiResponseException($this->value),
            CallFault::NotSaved, CallFault::AnswerLost, CallFault::StaffSkuSaved => new ExternalServiceUnavailableException($this->value),
        };
    }

    /**
     * Whether an item that no variation uses may stay in Linnworks when this call goes wrong.
     */
    public function isNeededToCleanUp(): bool
    {
        return $this === self::ReadItem || $this === self::ReadProduct || $this === self::DeleteItem;
    }

    private function isToShopwired(): bool
    {
        return $this === self::SaveSku || $this === self::ReadProduct;
    }
}
