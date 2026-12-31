<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageLayout;

/**
 * What can happen to the product in ShopWired between the change and the reading of its new listing.
 */
enum ShopStep: string
{
    case MovePicture = 'move picture';
    case AddPicture = 'add picture';
    case DeletePicture = 'delete picture';
    case RenumberPictures = 'renumber pictures';
    case PointVariation = 'point variation';
}
