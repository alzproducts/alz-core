<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Resources;

use DateTimeImmutable;
use DateTimeInterface;

final class DatedResource
{
    public function __construct(
        private readonly DateTimeImmutable $createdAt,
        private readonly ?DateTimeImmutable $updatedAt,
        private readonly NumberFormatterStub $number,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'createdAt' => $this->createdAt->format(DateTimeInterface::ATOM),
            'updatedAt' => $this->updatedAt?->format(DateTimeInterface::ATOM),
            'day' => $this->createdAt->format('Y-m-d'),
            'iso' => $this->createdAt->format(DateTimeInterface::ISO8601),
            'updatedDay' => $this->updatedAt?->format('Y-m-d'),
            'amount' => $this->number->format('0.00'),
        ];
    }
}

final class NumberFormatterStub
{
    public function format(string $pattern): string
    {
        return $pattern;
    }
}
