<?php

declare(strict_types=1);

namespace App\Domain\AdSpend\Enums;

enum AdSource: string
{
    case Google = 'Google';
    case Bing = 'Bing';
    case Facebook = 'Facebook';

    public function prefix(): string
    {
        return $this->value[0];
    }

    public function utmSource(): string
    {
        return \mb_strtolower($this->value);
    }
}
