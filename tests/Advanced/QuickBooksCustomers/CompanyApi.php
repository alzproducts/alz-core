<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use DOMDocument;
use DOMElement;
use LogicException;

/**
 * Answers the calls of one sync from the company, as QuickBooks' accounting API does.
 */
final class CompanyApi
{
    private int $calls = 0;

    private bool $failedACall = false;

    /**
     * @var list<string>
     */
    private array $createdNames = [];

    public function __construct(
        private readonly QuickBooksCompany $company,
        private readonly PlannedFault $plannedFault,
    ) {}

    /**
     * @return list<string> the display name of each create sent, refused and unanswered ones included
     */
    public function createdNames(): array
    {
        return $this->createdNames;
    }

    public function failedACall(): bool
    {
        return $this->failedACall;
    }

    public function answer(string $url, string $body): HttpReply
    {
        $fault = $this->plannedFault->at($this->calls++);
        $this->failedACall = $this->failedACall || $fault->endsTheSync();

        return match (\basename((string) \parse_url($url, PHP_URL_PATH))) {
            'query' => $this->find($body, $fault),
            'customer' => $this->create(self::fields($body), $fault),
            default => throw new LogicException("Finding or creating customers does not call {$url}"),
        };
    }

    private function find(string $text, CallFault $fault): HttpReply
    {
        $query = CustomerQuery::read($text);

        return match (true) {
            $fault === CallFault::Unavailable => HttpReply::unavailable(),
            $fault === CallFault::TimedOutUnsaved, $fault === CallFault::TimedOutSaved => HttpReply::timedOut(),
            $query === null => HttpReply::refused('4000', 'Error parsing query'),
            default => HttpReply::found($this->company->select($query)),
        };
    }

    /**
     * @param array<string, string> $fields
     */
    private function create(array $fields, CallFault $fault): HttpReply
    {
        $displayName = $fields['DisplayName'] ?? '';
        $this->createdNames[] = $displayName;

        if ($fault === CallFault::AnotherRunCreatesFirst) {
            $this->company->add($displayName, HolderKind::ActiveCustomer);
        }
        if ($fault === CallFault::Unavailable) {
            return HttpReply::unavailable();
        }
        if ($fault === CallFault::TimedOutUnsaved) {
            return HttpReply::timedOut();
        }

        $created = $this->company->add($displayName, HolderKind::ActiveCustomer, $fields);

        return match (true) {
            $fault === CallFault::TimedOutSaved => HttpReply::timedOut(),
            $created === null => HttpReply::refused('6240', 'Duplicate Name Exists Error'),
            default => HttpReply::created($created),
        };
    }

    /**
     * @return array<string, string> the text of each field, by its path of element names
     */
    private static function fields(string $body): array
    {
        $document = new DOMDocument();
        $customer = $body !== '' && $document->loadXML($body) ? $document->documentElement : null;
        if ($customer?->localName !== 'Customer') {
            throw new LogicException('A create did not send a customer');
        }

        return self::texts($customer, '');
    }

    /**
     * @return array<string, string>
     */
    private static function texts(DOMElement $parent, string $path): array
    {
        $texts = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $childPath = $path . (string) $child->localName;
                $texts += $child->firstElementChild === null
                    ? [$childPath => $child->textContent]
                    : self::texts($child, "{$childPath}/");
            }
        }

        return $texts;
    }
}
