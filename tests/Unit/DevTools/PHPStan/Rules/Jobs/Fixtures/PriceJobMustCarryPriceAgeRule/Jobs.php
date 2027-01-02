<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Fixtures\PriceJobMustCarryPriceAgeRule;

use App\Domain\Catalog\Product\Commands\UpdatePriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use DateTimeImmutable;

final class CarriesNoPrice extends AbstractJob
{
    public function __construct(public Sku $sku)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesOnlyThePrice extends AbstractJob
{
    public function __construct(public Money $price)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesAPriceInsideAnother extends AbstractJob
{
    public function __construct(public ProductRetailPricing $prices)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesPriceCommands extends AbstractJob
{
    /** @param list<UpdatePriceCommand> $commands */
    public function __construct(public array $commands)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesAPlainNumber extends AbstractJob
{
    public function __construct(public float $price)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class MayLackTheTimeOfTheChange extends AbstractJob
{
    public function __construct(public Money $price, public ?DateTimeImmutable $changedAt)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesTheTimeOfTheChange extends AbstractJob
{
    public function __construct(public Money $price, public DateTimeImmutable $changedAt)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesTheEarlierPrice extends AbstractJob
{
    public function __construct(public Money $price, public EarlierPrices $earlierPrices)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::PriceWrite;
    }

    public function vendors(): array
    {
        return [];
    }
}

final class CarriesAPriceOnAnotherProfile extends AbstractJob
{
    public function __construct(public Money $price)
    {
        parent::__construct();
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    public function vendors(): array
    {
        return [];
    }
}
