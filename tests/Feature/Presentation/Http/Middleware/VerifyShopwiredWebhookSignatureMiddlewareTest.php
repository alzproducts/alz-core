<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Middleware;

use App\Presentation\Http\Middleware\VerifyShopwiredWebhookSignatureMiddleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(VerifyShopwiredWebhookSignatureMiddleware::class)]
final class VerifyShopwiredWebhookSignatureMiddlewareTest extends TestCase
{
    private const string SECRET = 'test-webhook-secret-key';

    private const string BODY = '{"event":{"id":1,"topic":"order.updated","subjectId":42,"data":{}}}';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        \config(['shopwired.webhook_secret' => self::SECRET]);

        Route::post(
            '/_test/webhook',
            static fn(): JsonResponse => new JsonResponse(['ok' => true]),
        )->middleware(VerifyShopwiredWebhookSignatureMiddleware::class);
    }

    #[Test]
    public function it_returns_500_when_webhook_secret_is_null(): void
    {
        \config(['shopwired.webhook_secret' => null]);

        $response = $this->postWebhook(self::BODY, signature: 'any-value');

        $response->assertInternalServerError();
        $response->assertExactJson(['error' => ['type' => 'server_error', 'message' => 'Webhook secret not configured']]);
    }

    #[Test]
    public function it_returns_500_when_webhook_secret_is_empty_string(): void
    {
        \config(['shopwired.webhook_secret' => '']);

        $response = $this->postWebhook(self::BODY, signature: 'any-value');

        $response->assertInternalServerError();
        $response->assertExactJson(['error' => ['type' => 'server_error', 'message' => 'Webhook secret not configured']]);
    }

    #[Test]
    public function it_returns_403_when_signature_header_is_absent(): void
    {
        $response = $this->postWebhook(self::BODY, signature: null);

        $response->assertForbidden();
        $response->assertExactJson(['error' => ['type' => 'forbidden', 'message' => 'Missing signature']]);
    }

    #[Test]
    public function it_returns_403_when_signature_does_not_match_body(): void
    {
        $response = $this->postWebhook(self::BODY, signature: 'wrong-signature');

        $response->assertForbidden();
        $response->assertExactJson(['error' => ['type' => 'forbidden', 'message' => 'Invalid signature']]);
    }

    #[Test]
    public function it_passes_to_next_handler_when_signature_is_valid(): void
    {
        $response = $this->postWebhook(self::BODY, signature: $this->sign(self::BODY));

        $response->assertOk();
        $response->assertJson(['ok' => true]);
    }

    #[Test]
    public function it_responds_with_hashed_token_during_webhook_registration_handshake(): void
    {
        $payload = '{"verificationToken":"shopwired-challenge-abc"}';
        $expectedHash = \hash_hmac('sha256', 'shopwired-challenge-abc', self::SECRET);

        $response = $this->postWebhook($payload, signature: $this->sign($payload));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $response->assertContent($expectedHash);
    }

    #[Test]
    public function it_does_not_short_circuit_when_verification_token_is_empty_string(): void
    {
        $payload = '{"verificationToken":""}';

        $response = $this->postWebhook($payload, signature: $this->sign($payload));

        $response->assertOk();
        $response->assertJson(['ok' => true]);
    }

    private function sign(string $body): string
    {
        return \hash_hmac('sha256', $body, self::SECRET);
    }

    /**
     * @param string      $body      Raw request body (JSON)
     * @param string|null $signature Value for X-ShopWired-Signature header; null omits the header entirely
     */
    private function postWebhook(string $body, ?string $signature): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_X_SHOPWIRED_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/_test/webhook', [], [], [], $server, $body);
    }
}
