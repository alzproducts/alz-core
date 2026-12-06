<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Commands;

use App\Domain\CustomerService\Enums\ConversationStatus;
use App\Domain\CustomerService\Enums\ConversationType;
use App\Domain\CustomerService\Enums\Mailbox;
use App\Domain\CustomerService\ValueObjects\Tag;
use Webmozart\Assert\Assert;

final readonly class CreateCustomerConversationCommand
{
    public ?string $email;
    public string $name;
    public string $subject;
    public ?string $phone;

    /**
     * @param list<Tag> $tags
     */
    public function __construct(
        ?string $email,
        string $name,
        string $subject,
        public string $htmlBody,
        public Mailbox $mailbox,
        public ConversationType $type,
        public ConversationStatus $status,
        ?string $phone = null,
        /** @var list<Tag> */
        public array $tags = [],
    ) {
        Assert::true($email !== null || $phone !== null, 'email or phone required');

        $this->email = $email !== null ? \mb_strtolower(\mb_trim($email)) : null;
        $this->name = \mb_trim($name);
        $this->subject = \mb_trim($subject);
        $this->phone = $phone !== null ? \mb_trim($phone) : null;
    }
}
