<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Support;

use App\Infrastructure\Linnworks\LinnworksConfig;
use App\Infrastructure\Shopwired\ShopwiredConfig;
use App\Infrastructure\Support\ApiBodyRedactor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiBodyRedactor::class)]
#[Group('unit')]
final class ApiBodyRedactorTest extends TestCase
{
    #[Test]
    public function redacts_listed_fields_at_any_depth(): void
    {
        $logged = new ApiBodyRedactor()->redactData([
            'id' => 7,
            'email' => 'jo@example.test',
            'orders' => [
                ['reference' => 'A1', 'delivery' => ['fullName' => 'Jo Bloggs', 'country' => 'GB']],
                ['reference' => 'A2', 'delivery' => ['town' => 'Leeds', 'country' => 'GB']],
            ],
        ]);

        self::assertSame([
            'id' => 7,
            'email' => '[REDACTED]',
            'orders' => [
                ['reference' => 'A1', 'delivery' => ['fullName' => '[REDACTED]', 'country' => 'GB']],
                ['reference' => 'A2', 'delivery' => ['town' => '[REDACTED]', 'country' => 'GB']],
            ],
        ], self::decode($logged));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function listedSpellings(): iterable
    {
        foreach ([
            'postcode', 'PostCode', 'post_code',
            'billing_email', 'cEmailAddress', 'mobilePhone', 'telephoneNumber', 'firstName', 'companyName',
            'Address1', 'address_line_2', 'addressLine3', 'billing_address', 'admin_comments', 'Note', 'cardNumber',
        ] as $spelling) {
            yield $spelling => [$spelling];
        }
    }

    #[Test]
    #[DataProvider('listedSpellings')]
    public function redacts_fields_whatever_their_spelling(string $field): void
    {
        $logged = new ApiBodyRedactor()->redactData([$field => 'private', 'sku' => 'ABC-1']);

        self::assertSame([$field => '[REDACTED]', 'sku' => 'ABC-1'], self::decode($logged));
    }

    #[Test]
    public function keeps_fields_that_only_contain_a_listed_word(): void
    {
        $body = ['companyId' => 3, 'emailVerified' => true, 'notebookSku' => 'NB-1'];

        self::assertSame($body, self::decode(new ApiBodyRedactor()->redactData($body)));
    }

    #[Test]
    public function redacts_inside_json_text(): void
    {
        $logged = new ApiBodyRedactor()->redactData([
            'request' => '{"OrderId":"9","Customer":{"PostCode":"LS1 1AA","Country":"GB"}}',
            'fieldName' => 'SKU',
        ]);

        self::assertSame([
            'request' => '{"OrderId":"9","Customer":{"PostCode":"[REDACTED]","Country":"GB"}}',
            'fieldName' => 'SKU',
        ], self::decode($logged));
    }

    #[Test]
    public function redacts_the_extra_fields_an_api_adds(): void
    {
        $body = ['vatNumber' => 'GB123'];

        self::assertSame('{"vatNumber":"GB123"}', new ApiBodyRedactor()->redactData($body));
        self::assertSame('{"vatNumber":"[REDACTED]"}', new ApiBodyRedactor(['vat number'])->redactData($body));
    }

    #[Test]
    public function redacts_the_personal_fields_each_api_returns(): void
    {
        self::assertSame(
            '{"ContactName":"[REDACTED]","SecondaryTelNumber":"[REDACTED]","FaxNumber":"[REDACTED]","ChannelBuyerName":"[REDACTED]"}',
            new ApiBodyRedactor(LinnworksConfig::PERSONAL_FIELDS)->redactText(
                '{"ContactName":"Jo","SecondaryTelNumber":"01","FaxNumber":"02","ChannelBuyerName":"jo99"}',
            ),
        );
        self::assertSame(
            '{"date_of_birth":"[REDACTED]"}',
            new ApiBodyRedactor(ShopwiredConfig::PERSONAL_FIELDS)->redactText('{"date_of_birth":"1950-01-02"}'),
        );
    }

    #[Test]
    #[TestWith(["{\"name\":\"Caf\xE9\",\"email\":\"jo@example.test\"}"])]
    #[TestWith(["\xEF\xBB\xBF{\"email\":\"jo@example.test\"}"])]
    #[TestWith(['{"email":"jo@example.test"'])]
    public function never_logs_a_listed_value_from_json_it_struggles_to_read(string $body): void
    {
        self::assertStringNotContainsString('jo@', new ApiBodyRedactor()->redactText($body));
    }

    #[Test]
    public function a_long_body_is_cut_after_redaction(): void
    {
        $logged = new ApiBodyRedactor()->redactData([
            'title' => \str_repeat('x', 960),
            'email' => 'jo@example.test',
            'phone' => '01130000000',
        ]);

        self::assertSame(1000 + \mb_strlen('...(truncated)'), \mb_strlen($logged));
        self::assertStringEndsWith('...(truncated)', $logged);
        self::assertStringContainsString('"email":"[REDACTED]"', $logged);
        self::assertStringNotContainsString('jo@', $logged);
        self::assertStringNotContainsString('0113', $logged);
    }

    #[Test]
    public function leaves_text_that_is_not_json_unchanged(): void
    {
        self::assertSame('<h1>Bad gateway</h1>', new ApiBodyRedactor()->redactText('<h1>Bad gateway</h1>'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(string $logged): array
    {
        return (array) \json_decode($logged, true, flags: JSON_THROW_ON_ERROR);
    }
}
