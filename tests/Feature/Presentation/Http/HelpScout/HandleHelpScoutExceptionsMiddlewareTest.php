<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\HelpScout;

use App\Domain\CustomerService\Exceptions\CustomerServiceAgentNotFoundException;
use App\Presentation\Http\HelpScout\Middleware\HandleHelpScoutExceptionsMiddleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(HandleHelpScoutExceptionsMiddleware::class)]
final class HandleHelpScoutExceptionsMiddlewareTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Route::get(
            '/_test/helpscout/unlinked',
            static fn(): never => throw new CustomerServiceAgentNotFoundException('agent@example.com'),
        )->middleware(HandleHelpScoutExceptionsMiddleware::class);

        Route::get(
            '/_test/helpscout/linked',
            static fn(): JsonResponse => new JsonResponse(['ok' => true]),
        )->middleware(HandleHelpScoutExceptionsMiddleware::class);
    }

    #[Test]
    public function it_rejects_an_unlinked_agent_with_the_shared_error_envelope(): void
    {
        $response = $this->getJson('/_test/helpscout/unlinked');

        $response->assertForbidden();
        $response->assertExactJson([
            'error' => [
                'type' => 'forbidden',
                'message' => 'Your account is not linked to HelpScout. Contact admin.',
            ],
        ]);
    }

    #[Test]
    public function it_passes_a_linked_agent_through(): void
    {
        $response = $this->getJson('/_test/helpscout/linked');

        $response->assertOk();
        $response->assertExactJson(['ok' => true]);
    }
}
