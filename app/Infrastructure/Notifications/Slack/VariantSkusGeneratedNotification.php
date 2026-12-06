<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Slack;

use App\Domain\Shared\ValueObjects\DateFormat;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Slack\BlockKit\Blocks\ContextBlock;
use Illuminate\Notifications\Slack\BlockKit\Blocks\SectionBlock;
use Illuminate\Notifications\Slack\SlackMessage;

final class VariantSkusGeneratedNotification extends Notification
{
    private const int MAX_SKUS_SHOWN = 8;

    /**
     * @param list<string> $createdVariants
     */
    public function __construct(
        public readonly int $productId,
        public readonly string $productTitle,
        public readonly int $created,
        public readonly int $skipped,
        public readonly int $failed,
        public readonly array $createdVariants,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['slack'];
    }

    public function toSlack(object $notifiable): SlackMessage
    {
        $message = (new SlackMessage())
            ->text("Variant SKUs generated for {$this->productTitle}")
            ->headerBlock('Variant SKUs Generated')
            ->sectionBlock(function (SectionBlock $block): void {
                $block->text("*{$this->productTitle}* (ID: {$this->productId})")->markdown();
            })
            ->sectionBlock(function (SectionBlock $block): void {
                $stats = "Created: *{$this->created}* | Skipped: {$this->skipped} | Failed: {$this->failed}";
                $block->text($stats)->markdown();
            })
            ->dividerBlock();

        $this->appendVariantsList($message);

        return $message->contextBlock(static function (ContextBlock $block): void {
            $block->text('Generated at ' . \now()->format(DateFormat::DEFAULT_DATE_TIME_SECONDS_FORMAT));
        });
    }

    private function appendVariantsList(SlackMessage $message): void
    {
        if ($this->createdVariants === []) {
            return;
        }

        $message->sectionBlock(function (SectionBlock $block): void {
            $block->text($this->buildVariantList())->markdown();
        });
    }

    private function buildVariantList(): string
    {
        $visible = \array_slice($this->createdVariants, 0, self::MAX_SKUS_SHOWN);
        $lines = \array_map(static fn(string $variant): string => "`{$variant}`", $visible);
        $text = \implode("\n", $lines);

        $remaining = \count($this->createdVariants) - self::MAX_SKUS_SHOWN;
        if ($remaining > 0) {
            $text .= "\n+ {$remaining} more";
        }

        return $text;
    }
}
