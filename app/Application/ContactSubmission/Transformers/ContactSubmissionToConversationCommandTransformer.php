<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\Transformers;

use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\FormReference;
use App\Domain\ContactSubmission\ValueObjects\SelectedProduct;
use App\Domain\CustomerService\Enums\ConversationStatus;
use App\Domain\CustomerService\Enums\ConversationType;
use App\Domain\CustomerService\Enums\Mailbox;
use App\Domain\CustomerService\ValueObjects\Tag;

final readonly class ContactSubmissionToConversationCommandTransformer
{
    private const string TAG_WEB_FORM = 'web-form';

    public function transform(ContactSubmission $submission, FormReference $reference): CreateCustomerConversationCommand
    {
        return new CreateCustomerConversationCommand(
            email: $submission->form->email,
            name: $submission->form->name,
            subject: $submission->helpScoutSubject(),
            htmlBody: $this->buildBody($submission, $reference),
            mailbox: Mailbox::Support,
            type: ConversationType::Email,
            status: ConversationStatus::Active,
            phone: $submission->form->phone,
            tags: $this->buildTags($submission),
        );
    }

    private function buildBody(ContactSubmission $submission, FormReference $reference): string
    {
        $parts = [
            $this->buildContactHeader($submission),
            '<hr>',
            self::e($submission->form->message),
            ...$this->buildProductAndMetadataSections($submission),
            '<hr>',
            // intentional: a retry finds this conversation by searching for the reference in its body
            'Form reference: ' . $reference->value,
        ];

        return \implode("\n\n", $parts);
    }

    private function buildContactHeader(ContactSubmission $submission): string
    {
        $lines = [
            '<strong>Name:</strong> ' . self::e($submission->form->name),
            '<strong>Email:</strong> ' . self::e($submission->form->email),
            '<strong>Reason:</strong> ' . self::e($submission->form->reason->label()),
        ];

        if ($submission->form->phone !== null) {
            $lines[] = '<strong>Phone:</strong> ' . self::e($submission->form->phone);
        }

        return \implode("<br>\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function buildProductAndMetadataSections(ContactSubmission $submission): array
    {
        $sections = [];

        $productAndQuantity = $this->buildProductAndQuantity($submission);
        if ($productAndQuantity !== []) {
            $sections[] = \implode("<br>\n", $productAndQuantity);
        }

        $metadata = $this->buildMetadata($submission);
        if ($metadata !== []) {
            $sections[] = \implode("<br>\n", $metadata);
        }

        if ($sections === []) {
            return [];
        }

        return ['<hr>', ...$sections];
    }

    /**
     * @return list<string>
     */
    private function buildProductAndQuantity(ContactSubmission $submission): array
    {
        $lines = [];

        if ($submission->product !== null) {
            $lines[] = $this->formatProductIdentifier($submission->product);
        }

        if ($submission->product?->price !== null) {
            $lines[] = '<strong>Price (excl VAT):</strong> ' . self::e($submission->product->price->formatNet());
        }

        if ($submission->form->quantity !== null) {
            $lines[] = "<strong>Quantity:</strong> {$submission->form->quantity}";
        }

        return $lines;
    }

    private function formatProductIdentifier(SelectedProduct $product): string
    {
        $productName = self::buildProductName($product);

        if ($productName === null) {
            return $product->sku !== null
                ? '<strong>Product:</strong> ' . self::e($product->sku)
                : '<strong>Product:</strong> #' . $product->productId->value;
        }

        $line = '<strong>Product:</strong> ' . $productName;
        if ($product->sku !== null) {
            $line .= ' - ' . self::e($product->sku);
        }

        return $line;
    }

    private static function buildProductName(SelectedProduct $product): ?string
    {
        if ($product->title === null) {
            return null;
        }

        $escapedTitle = self::e($product->title);

        return $product->url !== null
            ? '<a href="' . self::e($product->url) . '">' . $escapedTitle . '</a>'
            : $escapedTitle;
    }

    /**
     * @return list<string>
     */
    private function buildMetadata(ContactSubmission $submission): array
    {
        $metadata = [];

        if ($submission->form->customerType !== null) {
            $metadata[] = '<strong>Customer Type:</strong> ' . self::e($submission->form->customerType->label());
        }

        if ($submission->form->orderNumber !== null) {
            $metadata[] = '<strong>Order Number:</strong> ' . self::e($submission->form->orderNumber);
        }

        if ($submission->form->deliveryPostcode !== null) {
            $metadata[] = '<strong>Delivery Postcode:</strong> ' . self::e($submission->form->deliveryPostcode);
        }

        return $metadata;
    }

    /**
     * @return array{Tag, Tag}
     */
    private function buildTags(ContactSubmission $submission): array
    {
        return [
            Tag::fromName(self::TAG_WEB_FORM),
            $submission->form->reason->toTag(),
        ];
    }

    private static function e(string $value): string
    {
        return \htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
