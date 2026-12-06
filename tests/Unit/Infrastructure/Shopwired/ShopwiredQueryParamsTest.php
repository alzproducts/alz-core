<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShopwiredQueryParams::class)]
final class ShopwiredQueryParamsTest extends TestCase
{
    #[Test]
    public function explicit_fields_request_every_embed_under_its_camel_case_name(): void
    {
        $query = new ShopwiredQueryParams()
            ->withEmbeds(['custom_fields', 'billing_address'])
            ->withFields(['id', 'customFields'])
            ->toArray();

        self::assertSame('custom_fields,billing_address', $query['embed']);
        self::assertSame('id,customFields,billingAddress', $query['fields']);
    }

    #[Test]
    public function embeds_alone_leave_fields_unrestricted(): void
    {
        $query = new ShopwiredQueryParams()->withEmbeds(['custom_fields'])->toArray();

        self::assertArrayNotHasKey('fields', $query);
    }
}
