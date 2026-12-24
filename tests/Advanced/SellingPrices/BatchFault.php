<?php

declare(strict_types=1);

namespace Tests\Advanced\SellingPrices;

/**
 * What happens to one batch of prices sent to ShopWired. The first case is no fault, so failing histories shrink towards it.
 */
enum BatchFault: int
{
    case None = 0;

    case Refused = 1;

    case AnswerLost = 2;

    case AnswerLostAfterFirstSku = 3;
}
