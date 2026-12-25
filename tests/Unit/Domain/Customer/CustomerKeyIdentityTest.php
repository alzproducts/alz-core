<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Customer;

use App\Domain\Customer\ValueObjects\CustomerKeyIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerKeyIdentity::class)]
final class CustomerKeyIdentityTest extends TestCase
{
    #[Test]
    public function prefers_the_billing_email_and_ignores_case_and_outer_spaces(): void
    {
        self::assertSame('email:buyer@example.test', self::identity(billingEmail: ' Buyer@Example.TEST ')->text());
    }

    #[Test]
    public function falls_back_to_the_delivery_email(): void
    {
        self::assertSame('email:recipient@example.test', self::identity(billingEmail: '  ')->text());
    }

    #[Test]
    public function falls_back_to_postcode_and_name(): void
    {
        $spaced = self::identity(billingEmail: '', deliveryEmail: null, postcode: ' te1  1st', name: 'Jo  Buyer ');
        $compact = self::identity(billingEmail: '', deliveryEmail: null, postcode: 'TE11ST', name: 'jo buyer');

        self::assertSame('address:te11st:jo buyer', $spaced->text());
        self::assertSame($spaced->text(), $compact->text());
    }

    #[Test]
    public function prefers_the_company_name(): void
    {
        self::assertSame(
            'address:te11st:acme care',
            self::identity(billingEmail: '', deliveryEmail: '', company: 'Acme Care')->text(),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incompleteAddresses(): iterable
    {
        yield 'nothing' => ['', ' '];
        yield 'a postcode shared by many customers' => ['TE1 1ST', ''];
        yield 'a name shared by many customers' => ['', 'Jo Buyer'];
    }

    #[Test]
    #[DataProvider('incompleteAddresses')]
    public function has_no_text_without_an_email_or_a_whole_address_identity(string $postcode, string $name): void
    {
        self::assertNull(self::identity(billingEmail: '', deliveryEmail: '', postcode: $postcode, name: $name)->text());
    }

    private static function identity(
        ?string $billingEmail,
        ?string $deliveryEmail = 'recipient@example.test',
        ?string $postcode = 'TE1 1ST',
        ?string $name = 'Jo Buyer',
        ?string $company = null,
    ): CustomerKeyIdentity {
        return new CustomerKeyIdentity($billingEmail, $deliveryEmail, $postcode, $name, $company);
    }
}
