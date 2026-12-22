<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\HelpScout;

use App\Application\Contracts\HelpScout\AgentsClientInterface;
use App\Application\Contracts\HelpScout\ConversationsClientInterface;
use App\Application\Contracts\HelpScout\MailboxesClientInterface;
use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Domain\CustomerService\ValueObjects\Conversation;
use App\Providers\HelpScoutServiceProvider;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class EscalationsConfigFreshnessTest extends TestCase
{
    use DatabaseTransactions;
    use SendsRoleTokens;

    private const string ENDPOINT = '/api/helpscout/conversations/escalations';

    /** @var list<list<ConversationQueryParams>> */
    private array $fetchedBatches = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config([
            'helpscout.mailboxes' => ['support' => 100, 'purchase_orders' => 200, 'suppliers_purchasing' => 300, 'accounts' => 400],
        ]);
        $this->fakeSupabaseJwks();
        $this->fakeHelpScout();
        $this->saveConfig(24, 4, 'urgent', 'spam', 'to-do');
    }

    #[Test]
    public function escalations_use_config_saved_since_the_last_request(): void
    {
        $this->asRole('standard')->getJson(self::ENDPOINT)->assertOk();
        $this->saveConfig(48, 8, 'vip', 'on-hold', 'escalated');

        $this->asRole('standard')->getJson(self::ENDPOINT)->assertOk();

        self::assertCount(2, $this->fetchedBatches);
        $this->assertBatchUsesSecondConfig($this->fetchedBatches[1]);
    }

    #[Test]
    public function force_refresh_uses_config_saved_since_the_last_request(): void
    {
        $this->asRole('standard')->getJson(self::ENDPOINT)->assertOk();
        $this->saveConfig(48, 8, 'vip', 'on-hold', 'escalated');

        $this->asRole('standard')->postJson(self::ENDPOINT)->assertOk();

        self::assertCount(2, $this->fetchedBatches);
        $this->assertBatchUsesSecondConfig($this->fetchedBatches[1]);
    }

    #[Test]
    public function repeated_conversation_query_is_served_from_the_cache(): void
    {
        $this->asRole('standard')->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.0.id', 501);
        $this->asRole('standard')->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.0.id', 501);

        self::assertCount(1, $this->fetchedBatches);
    }

    /**
     * @param list<ConversationQueryParams> $batch
     */
    private function assertBatchUsesSecondConfig(array $batch): void
    {
        $priority = ['vip', '(waitingSince:[* TO NOW-8HOUR] AND -tag:"on-hold")'];
        $standard = [null, '(waitingSince:[* TO NOW-48HOUR] AND -tag:"on-hold")'];

        self::assertSame(
            [$priority, $standard, $priority, $standard, ['escalated', null]],
            \array_map(static fn(ConversationQueryParams $params): array => [$params->tag, $params->query], $batch),
        );
    }

    private function fakeHelpScout(): void
    {
        // intentional: a deferred provider that loads after the fakes are bound replaces them
        $this->app->register(HelpScoutServiceProvider::class);

        $conversation = new Conversation(
            id: 501,
            number: 1501,
            subject: 'Late order',
            status: 'active',
            mailboxId: 100,
            createdAt: new DateTimeImmutable('2026-12-01'),
            updatedAt: null,
            userUpdatedAt: null,
            customerWaitingSince: null,
            snooze: null,
            tags: [],
            customer: null,
            assignee: null,
        );

        $conversations = Mockery::mock(ConversationsClientInterface::class);
        $conversations->allows('getConversationsBatch')->andReturnUsing(
            function (array $queries) use ($conversation): array {
                $this->fetchedBatches[] = $queries;

                return \array_map(static fn(): array => [$conversation], $queries);
            },
        );
        $this->app->instance(ConversationsClientInterface::class, $conversations);

        $mailboxes = Mockery::mock(MailboxesClientInterface::class);
        $mailboxes->allows('list')->andReturn([]);
        $this->app->instance(MailboxesClientInterface::class, $mailboxes);
        $this->app->instance(AgentsClientInterface::class, Mockery::mock(AgentsClientInterface::class));
    }

    private function saveConfig(int $lateHours, int $latePriorityHours, string $priorityTag, string $excludedTag, string $assignedTag): void
    {
        DB::table('config.dashboard')->updateOrInsert(
            ['table_name' => 'hs_escalations'],
            [
                'enabled' => true,
                'settings' => \json_encode([
                    'lateThresholdHours' => $lateHours,
                    'latePriorityThresholdHours' => $latePriorityHours,
                    'priorityTags' => [$priorityTag],
                    'excludedTags' => [$excludedTag],
                    'assignedTag' => $assignedTag,
                ], \JSON_THROW_ON_ERROR),
            ],
        );
    }
}
