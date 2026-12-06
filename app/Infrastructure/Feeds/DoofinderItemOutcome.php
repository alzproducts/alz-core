<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

enum DoofinderItemOutcome
{
    case Unreadable;
    case Copied;
    case TitleSubstituted;

    public static function fromTransformedItem(DoofinderTransformedItem $item): self
    {
        return $item->titleSubstituted ? self::TitleSubstituted : self::Copied;
    }
}
