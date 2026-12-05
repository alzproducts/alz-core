<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\ValueObjects;

use DateTimeImmutable;

final readonly class ContactSubmission
{
    public function __construct(
        public ContactFormData $form,
        public ConsentStatus $consent,
        public MarketingAttribution $attribution,
        public SubmissionContext $context,
        public ?SelectedProduct $product = null,
        public ?string $shopwiredCustomerId = null,
        public ?DateTimeImmutable $submittedAt = null,
    ) {}

    // intentional: no order number; it is unvalidated customer input.
    public function helpScoutSubject(): string
    {
        $reason = $this->form->reason->label();

        return "[{$reason}] Contact Us Form";
    }
}
