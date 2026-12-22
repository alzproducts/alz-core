<?php

declare(strict_types=1);

namespace Tests\Integration\ContactSubmission;

use App\Application\ContactSubmission\UseCases\ProcessContactSubmissionUseCase;
use App\Application\Contracts\ContactSubmission\ContactFormDispatcherInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\HelpScout\ConversationWriteClientInterface;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\Customer\Enums\CustomerType;
use App\Domain\CustomerService\Enums\Mailbox;
use App\Infrastructure\Ingest\ContactSubmission\Models\ContactSubmissionActionModel;
use App\Infrastructure\Ingest\ContactSubmission\Models\ContactSubmissionModel;
use App\Infrastructure\Jobs\ContactForm\ProcessContactSubmissionJob;
use Faker\Generator;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ProcessContactSubmissionJob::class)]
#[Group('integration')]
#[Group('slack')]
final class ContactFormEndToEndTest extends TestCase
{
    private Generator $faker;
    private int $mockConversationId;

    /** @var list<string> Submission IDs to clean up */
    private array $createdSubmissionIds = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = $this->app->make(Generator::class, ['locale' => 'en_GB']);
        $this->mockConversationId = $this->faker->numberBetween(1000000, 9999999);
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->createdSubmissionIds as $submissionId) {
            ContactSubmissionActionModel::query()
                ->where('contact_submission_id', $submissionId)
                ->delete();

            ContactSubmissionModel::query()
                ->where('id', $submissionId)
                ->delete();
        }

        parent::tearDown();
    }

    #[Test]
    public function complete_flow_creates_submission_and_helpscout_conversation(): void
    {
        Queue::fake();

        $capturedCommand = null;
        $this->mockHelpScoutClient(function (CreateCustomerConversationCommand $command) use (&$capturedCommand): int {
            $capturedCommand = $command;

            return $this->mockConversationId;
        });

        $payload = $this->buildFakePayload();

        $response = $this->postJson('/api/contact', $payload);

        $response->assertOk();
        $submissionId = $response->json('id');
        self::assertNotNull($submissionId);
        self::assertIsString($submissionId);

        $this->createdSubmissionIds[] = $submissionId;

        $submission = ContactSubmissionModel::query()->where('id', $submissionId)->first();
        self::assertNotNull($submission);
        self::assertSame($payload['form']['email'], $submission->email);
        self::assertSame($payload['form']['name'], $submission->name);
        self::assertSame($payload['form']['message'], $submission->message);

        $action = ContactSubmissionActionModel::query()
            ->where('contact_submission_id', $submissionId)
            ->first();
        self::assertNotNull($action);
        self::assertSame(ActionStatus::Pending, $action->status);

        $job = new ProcessContactSubmissionJob($submissionId, $action->id);
        $job->handle(
            \app(ProcessContactSubmissionUseCase::class),
            \app(ContactSubmissionActionRepositoryInterface::class),
            \app(ContactSubmissionRepositoryInterface::class),
        );

        self::assertNotNull($capturedCommand, 'HelpScout client should have been called');
        self::assertSame(\mb_strtolower($payload['form']['email']), $capturedCommand->email);
        self::assertSame($payload['form']['name'], $capturedCommand->name);
        self::assertSame(Mailbox::Support, $capturedCommand->mailbox);
        self::assertStringContainsString($payload['form']['message'], $capturedCommand->htmlBody);

        $action->refresh();
        self::assertSame(ActionStatus::Completed, $action->status);
        self::assertSame((string) $this->mockConversationId, $action->external_id);
    }

    #[Test]
    public function submission_with_product_includes_product_in_helpscout_body(): void
    {
        $capturedCommand = null;
        $this->mockHelpScoutClient(function (CreateCustomerConversationCommand $command) use (&$capturedCommand): int {
            $capturedCommand = $command;

            return $this->mockConversationId;
        });

        $payload = $this->buildFakePayloadWithProduct();

        $response = $this->postJson('/api/contact', $payload);
        $response->assertOk();
        $submissionId = $response->json('id');
        $this->createdSubmissionIds[] = $submissionId;

        $action = ContactSubmissionActionModel::query()
            ->where('contact_submission_id', $submissionId)
            ->first();

        $job = new ProcessContactSubmissionJob($submissionId, $action->id);
        $job->handle(
            \app(ProcessContactSubmissionUseCase::class),
            \app(ContactSubmissionActionRepositoryInterface::class),
            \app(ContactSubmissionRepositoryInterface::class),
        );

        self::assertNotNull($capturedCommand);
        self::assertStringContainsString("<strong>Product:</strong> <a href=\"{$payload['product']['url']}\">{$payload['product']['title']}</a> - {$payload['product']['sku']}", $capturedCommand->htmlBody);
        self::assertStringContainsString("<strong>Price (excl VAT):</strong> {$payload['product']['price']}", $capturedCommand->htmlBody);
    }

    #[Test]
    public function submission_with_customer_type_includes_metadata_in_helpscout_body(): void
    {
        $capturedCommand = null;
        $this->mockHelpScoutClient(function (CreateCustomerConversationCommand $command) use (&$capturedCommand): int {
            $capturedCommand = $command;

            return $this->mockConversationId;
        });

        $payload = $this->buildFakePayload();
        $payload['form']['customer_type'] = 'nhs';
        $payload['form']['order_number'] = 'ORD-' . $this->faker->numerify('######');
        $payload['form']['delivery_postcode'] = $this->faker->postcode();

        $response = $this->postJson('/api/contact', $payload);
        $response->assertOk();
        $submissionId = $response->json('id');
        $this->createdSubmissionIds[] = $submissionId;

        $action = ContactSubmissionActionModel::query()
            ->where('contact_submission_id', $submissionId)
            ->first();

        $job = new ProcessContactSubmissionJob($submissionId, $action->id);
        $job->handle(
            \app(ProcessContactSubmissionUseCase::class),
            \app(ContactSubmissionActionRepositoryInterface::class),
            \app(ContactSubmissionRepositoryInterface::class),
        );

        self::assertNotNull($capturedCommand);
        self::assertStringContainsString('<strong>Customer Type:</strong> ' . CustomerType::Nhs->label(), $capturedCommand->htmlBody);
        self::assertStringContainsString("<strong>Order Number:</strong> {$payload['form']['order_number']}", $capturedCommand->htmlBody);
        self::assertStringContainsString("<strong>Delivery Postcode:</strong> {$payload['form']['delivery_postcode']}", $capturedCommand->htmlBody);
    }

    #[Test]
    public function submission_dispatches_its_processing(): void
    {
        $dispatched = [];
        $this->mock(
            ContactFormDispatcherInterface::class,
            static function (MockInterface $mock) use (&$dispatched): void {
                $mock->shouldReceive('dispatchContactSubmissionProcessing')
                    ->once()
                    ->andReturnUsing(static function (string $submissionId, string $actionId) use (&$dispatched): void {
                        $dispatched = [$submissionId, $actionId];
                    });
            },
        );

        $response = $this->postJson('/api/contact', $this->buildFakePayload());
        $response->assertOk();
        $this->createdSubmissionIds[] = $response->json('id');

        self::assertSame($response->json('id'), $dispatched[0] ?? null);
        self::assertNotSame('', $dispatched[1] ?? '');
    }

    #[Test]
    public function pii_is_excluded_from_helpscout_body(): void
    {
        $capturedCommand = null;
        $this->mockHelpScoutClient(function (CreateCustomerConversationCommand $command) use (&$capturedCommand): int {
            $capturedCommand = $command;

            return $this->mockConversationId;
        });

        $payload = $this->buildFakePayloadWithAllFields();

        $response = $this->postJson('/api/contact', $payload);
        $response->assertOk();
        $submissionId = $response->json('id');
        $this->createdSubmissionIds[] = $submissionId;

        $action = ContactSubmissionActionModel::query()
            ->where('contact_submission_id', $submissionId)
            ->first();

        $job = new ProcessContactSubmissionJob($submissionId, $action->id);
        $job->handle(
            \app(ProcessContactSubmissionUseCase::class),
            \app(ContactSubmissionActionRepositoryInterface::class),
            \app(ContactSubmissionRepositoryInterface::class),
        );

        self::assertNotNull($capturedCommand);
        self::assertStringNotContainsString($payload['attribution']['gclid'], $capturedCommand->htmlBody);
        self::assertStringNotContainsString($payload['attribution']['msclkid'], $capturedCommand->htmlBody);
        self::assertStringNotContainsString($payload['attribution']['fbclid'], $capturedCommand->htmlBody);
        self::assertStringNotContainsString($payload['attribution']['utm_source'], $capturedCommand->htmlBody);
        self::assertStringNotContainsString($payload['context']['user_agent'], $capturedCommand->htmlBody);
        self::assertStringNotContainsString($payload['context']['page_url'], $capturedCommand->htmlBody);
    }

    /**
     * @param callable(CreateCustomerConversationCommand): int $callback
     */
    private function mockHelpScoutClient(callable $callback): void
    {
        $this->mock(
            ConversationWriteClientInterface::class,
            static function (MockInterface $mock) use ($callback): void {
                $mock->shouldReceive('createConversationFromCustomer')
                    ->andReturnUsing($callback);
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFakePayload(): array
    {
        return [
            'form' => [
                'name' => $this->faker->name(),
                'email' => $this->faker->safeEmail(),
                'reason' => $this->faker->randomElement(ContactReason::cases())->label(),
                'message' => $this->faker->paragraph(3),
            ],
            'consent' => [
                'marketing' => $this->faker->boolean(),
                'statistics' => $this->faker->boolean(),
                'preferences' => $this->faker->boolean(),
                'has_responded' => true,
            ],
            'context' => [
                'timestamp' => \now()->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFakePayloadWithProduct(): array
    {
        $payload = $this->buildFakePayload();
        $payload['product'] = [
            'product_id' => $this->faker->numberBetween(10000, 99999),
            'sku' => $this->faker->regexify('[A-Z]{2,4}-[0-9]{3,5}'),
            'source' => 'recently_viewed',
            'title' => $this->faker->words(4, true),
            'price' => \number_format($this->faker->randomFloat(2, 10, 500), 2, '.', ''),
            'quantity' => $this->faker->numberBetween(1, 5),
            'url' => $this->faker->url(),
        ];

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFakePayloadWithAllFields(): array
    {
        $payload = $this->buildFakePayloadWithProduct();

        $payload['form']['phone'] = $this->faker->phoneNumber();
        $payload['form']['customer_type'] = $this->faker->randomElement([
            'personal', 'nhs', 'government', 'care_home', 'charity', 'other_business',
        ]);
        $payload['form']['order_number'] = 'ORD-' . $this->faker->numerify('######');
        $payload['form']['delivery_postcode'] = $this->faker->postcode();

        $payload['attribution'] = [
            'gclid' => $this->faker->regexify('[a-zA-Z0-9]{20,40}'),
            'msclkid' => $this->faker->regexify('[a-zA-Z0-9]{20,40}'),
            'fbclid' => $this->faker->regexify('[a-zA-Z0-9]{20,40}'),
            'utm_source' => $this->faker->randomElement(['google', 'facebook', 'email']),
            'utm_medium' => $this->faker->randomElement(['cpc', 'organic', 'social']),
            'utm_campaign' => $this->faker->slug(3),
        ];

        $payload['context']['page_url'] = $this->faker->url();
        $payload['context']['referrer_url'] = $this->faker->url();
        $payload['context']['user_agent'] = $this->faker->userAgent();

        $payload['user'] = [
            'customer_id' => $this->faker->uuid(),
            'session_id' => $this->faker->uuid(),
        ];

        return $payload;
    }
}
