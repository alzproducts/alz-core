<?php

declare(strict_types=1);

namespace Fixtures\RawShopwiredTableReadRule\Migrations;

final class Exempt
{
    public const string SQL = 'SELECT id FROM shopwired.orders';
}
