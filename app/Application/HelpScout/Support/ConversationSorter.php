<?php

declare(strict_types=1);

namespace App\Application\HelpScout\Support;

use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Domain\CustomerService\ValueObjects\ConversationTag;
use App\Domain\CustomerService\ValueObjects\EscalationsConfig;

final class ConversationSorter
{
    /**
     * @var array<string, int>
     */
    private const array STATUS_PRIORITY = [
        'active' => 0,
        'pending' => 1,
    ];

    /**
     * @param list<Conversation> $conversations
     *
     * @return list<Conversation>
     */
    public static function byStatusAndDate(array $conversations): array
    {
        if ($conversations === []) {
            return [];
        }

        \usort($conversations, self::compareByStatusAndDate(...));

        return $conversations;
    }

    private static function compareByStatusAndDate(Conversation $a, Conversation $b): int
    {
        $statusA = self::STATUS_PRIORITY[$a->status] ?? 2;
        $statusB = self::STATUS_PRIORITY[$b->status] ?? 2;

        if ($statusA !== $statusB) {
            return $statusA <=> $statusB;
        }

        $timeA = $a->userUpdatedAt ?? $a->updatedAt ?? $a->createdAt;
        $timeB = $b->userUpdatedAt ?? $b->updatedAt ?? $b->createdAt;

        return $timeB <=> $timeA;
    }

    /**
     * @param list<Conversation> $conversations
     *
     * @return list<Conversation>
     */
    public static function byPriorityHierarchy(array $conversations, EscalationsConfig $config): array
    {
        if ($conversations === []) {
            return [];
        }

        \usort($conversations, static function (Conversation $a, Conversation $b) use ($config): int {
            $priorityA = self::getPriorityLevel($a, $config);
            $priorityB = self::getPriorityLevel($b, $config);

            if ($priorityA !== $priorityB) {
                return $priorityA <=> $priorityB;
            }

            return self::compareWaitingSince($a, $b);
        });

        return $conversations;
    }

    private static function getPriorityLevel(Conversation $conversation, EscalationsConfig $config): int
    {
        if (\array_any($conversation->tags, static fn(ConversationTag $tag): bool => $config->isPriorityTag($tag->name))) {
            return 1;
        }

        if (\array_any($conversation->tags, static fn(ConversationTag $tag): bool => $config->isAssignedTag($tag->name))) {
            return 2;
        }

        return 3;
    }

    private static function compareWaitingSince(Conversation $a, Conversation $b): int
    {
        $waitingA = $a->customerWaitingSince;
        $waitingB = $b->customerWaitingSince;

        if (($waitingA === null) && ($waitingB === null)) {
            return 0;
        }

        if ($waitingA === null) {
            return 1;
        }

        if ($waitingB === null) {
            return -1;
        }

        return $waitingA <=> $waitingB;
    }
}
