<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

final readonly class ConsentStatus
{
    public function __construct(
        public bool $marketing,
        public bool $statistics,
        public bool $preferences,
        public bool $hasResponded,
    ) {}

    public static function denied(): self
    {
        return new self(
            marketing: false,
            statistics: false,
            preferences: false,
            hasResponded: false,
        );
    }

    public function hasAnyConsent(): bool
    {
        return $this->marketing || $this->statistics || $this->preferences;
    }
}
