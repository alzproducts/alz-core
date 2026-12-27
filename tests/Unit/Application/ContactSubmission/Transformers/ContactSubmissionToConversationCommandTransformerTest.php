<?php

declare(strict_types=1);

namespace Tests\Unit\Application\ContactSubmission\Transformers;

use App\Application\ContactSubmission\Transformers\ContactSubmissionToConversationCommandTransformer;
use App\Application\HelpScout\Commands\CreateCustomerConversationCommand;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\Enums\ProductSource;
use App\Domain\ContactSubmission\ValueObjects\ConsentStatus;
use App\Domain\ContactSubmission\ValueObjects\ContactFormData;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\ContactSubmission\ValueObjects\FormReference;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\ContactSubmission\ValueObjects\SelectedProduct;
use App\Domain\ContactSubmission\ValueObjects\SubmissionContext;
use App\Domain\Customer\Enums\CustomerType;
use App\Domain\CustomerService\Enums\ConversationStatus;
use App\Domain\CustomerService\Enums\ConversationType;
use App\Domain\CustomerService\Enums\Mailbox;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContactSubmissionToConversationCommandTransformer::class)]
final class ContactSubmissionToConversationCommandTransformerTest extends TestCase
{
    private const string SUBMISSION_ID = '0b7e4c1a-5d2f-4e8b-9a63-7c1d2e3f4a5b';

    private ContactSubmissionToConversationCommandTransformer $transformer;

    protected function setUp(): void
    {
        $this->transformer = new ContactSubmissionToConversationCommandTransformer();
    }

    #[Test]
    public function transform_returns_correct_email_from_form(): void
    {
        $submission = $this->createSubmission(email: 'customer@example.com');

        $command = $this->transform($submission);

        self::assertSame('customer@example.com', $command->email);
    }

    #[Test]
    public function transform_returns_correct_name_from_form(): void
    {
        $submission = $this->createSubmission(name: 'John Smith');

        $command = $this->transform($submission);

        self::assertSame('John Smith', $command->name);
    }

    #[Test]
    public function transform_returns_subject_from_helpScoutSubject(): void
    {
        $submission = $this->createSubmission(reason: ContactReason::ProductInformation);

        $command = $this->transform($submission);

        self::assertSame('[Product Information] Contact Us Form', $command->subject);
    }

    #[Test]
    public function transform_uses_support_mailbox(): void
    {
        $submission = $this->createSubmission();

        $command = $this->transform($submission);

        self::assertSame(Mailbox::Support, $command->mailbox);
    }

    #[Test]
    public function transform_uses_email_type(): void
    {
        $submission = $this->createSubmission();

        $command = $this->transform($submission);

        self::assertSame(ConversationType::Email, $command->type);
    }

    #[Test]
    public function transform_uses_active_status(): void
    {
        $submission = $this->createSubmission();

        $command = $this->transform($submission);

        self::assertSame(ConversationStatus::Active, $command->status);
    }

    #[Test]
    public function transform_includes_phone_when_present(): void
    {
        $submission = $this->createSubmission(phone: '+44 7911 123456');

        $command = $this->transform($submission);

        self::assertSame('+44 7911 123456', $command->phone);
    }

    #[Test]
    public function transform_phone_is_null_when_not_present(): void
    {
        $submission = $this->createSubmission(phone: null);

        $command = $this->transform($submission);

        self::assertNull($command->phone);
    }

    #[Test]
    public function body_starts_with_contact_header(): void
    {
        $submission = $this->createSubmission(name: 'Jane Doe');

        $command = $this->transform($submission);

        self::assertStringStartsWith('<strong>Name:</strong> Jane Doe', $command->htmlBody);
    }

    #[Test]
    public function body_includes_name_in_header(): void
    {
        $submission = $this->createSubmission(name: 'John Smith');

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Name:</strong> John Smith', $command->htmlBody);
    }

    #[Test]
    public function body_includes_email_in_header(): void
    {
        $submission = $this->createSubmission(email: 'customer@example.com');

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Email:</strong> customer@example.com', $command->htmlBody);
    }

    #[Test]
    public function body_includes_reason_in_header(): void
    {
        $submission = $this->createSubmission(reason: ContactReason::ProductInformation);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Reason:</strong> Product Information', $command->htmlBody);
    }

    #[Test]
    public function body_includes_phone_in_header_when_present(): void
    {
        $submission = $this->createSubmission(phone: '+44 7911 123456');

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Phone:</strong> +44 7911 123456', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_phone_from_header_when_absent(): void
    {
        $submission = $this->createSubmission(phone: null);

        $command = $this->transform($submission);

        self::assertStringNotContainsString('<strong>Phone:</strong>', $command->htmlBody);
    }

    #[Test]
    public function body_includes_hr_separator_after_header(): void
    {
        $submission = $this->createSubmission();

        $command = $this->transform($submission);

        self::assertStringContainsString('<hr>', $command->htmlBody);
    }

    #[Test]
    public function body_includes_customer_message(): void
    {
        $submission = $this->createSubmission(message: 'I need help with my order.');

        $command = $this->transform($submission);

        self::assertStringContainsString('I need help with my order.', $command->htmlBody);
    }

    #[Test]
    public function body_escapes_html_in_message(): void
    {
        $submission = $this->createSubmission(message: '<script>alert("xss")</script>');

        $command = $this->transform($submission);

        self::assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $command->htmlBody);
        self::assertStringNotContainsString('<script>', $command->htmlBody);
    }

    #[Test]
    public function body_shows_product_id_fallback_when_no_title_or_sku(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345));
        $submission = $this->createSubmission(product: $product);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Product:</strong> #12345', $command->htmlBody);
    }

    #[Test]
    public function body_shows_sku_fallback_when_no_title(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345), sku: 'ABC-123');
        $submission = $this->createSubmission(product: $product);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Product:</strong> ABC-123', $command->htmlBody);
    }

    #[Test]
    public function body_shows_linked_title_with_sku_when_url_present(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345), sku: 'ABC-123', title: 'Premium Walker', url: 'https://example.com/product');
        $submission = $this->createSubmission(product: $product);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Product:</strong> <a href="https://example.com/product">Premium Walker</a> - ABC-123', $command->htmlBody);
    }

    #[Test]
    public function body_shows_plain_title_with_sku_when_no_url(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345), sku: 'ABC-123', title: 'Premium Walker');
        $submission = $this->createSubmission(product: $product);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Product:</strong> Premium Walker - ABC-123', $command->htmlBody);
    }

    #[Test]
    public function body_shows_linked_title_without_sku(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345), title: 'Premium Walker', url: 'https://example.com/product');
        $submission = $this->createSubmission(product: $product);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Product:</strong> <a href="https://example.com/product">Premium Walker</a>', $command->htmlBody);
        self::assertStringNotContainsString('ABC-123', $command->htmlBody);
    }

    #[Test]
    public function body_includes_product_price_when_present(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345), price: Money::exclusive(149.99));
        $submission = $this->createSubmission(product: $product);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Price (excl VAT):</strong> 149.99', $command->htmlBody);
    }

    #[Test]
    public function body_includes_quantity_once_with_a_product(): void
    {
        $product = new SelectedProduct(productId: IntId::from(12345), price: Money::exclusive(149.99));
        $submission = $this->createSubmission(product: $product, quantity: 5);

        $command = $this->transform($submission);

        self::assertStringContainsString("149.99<br>\n<strong>Quantity:</strong> 5", $command->htmlBody);
        self::assertSame(1, \mb_substr_count($command->htmlBody, 'Quantity:'));
    }

    #[Test]
    public function body_includes_quantity_without_a_product(): void
    {
        $command = $this->transform($this->createSubmission(product: null, quantity: 25));

        self::assertStringContainsString("\n<strong>Quantity:</strong> 25\n", $command->htmlBody);
        self::assertSame(1, \mb_substr_count($command->htmlBody, 'Quantity:'));
    }

    #[Test]
    public function body_excludes_quantity_when_absent(): void
    {
        $command = $this->transform($this->createSubmission(product: new SelectedProduct(productId: IntId::from(12345))));

        self::assertStringNotContainsString('Quantity:', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_product_section_when_no_product(): void
    {
        $submission = $this->createSubmission(product: null);

        $command = $this->transform($submission);

        self::assertStringNotContainsString('Product:', $command->htmlBody);
    }

    #[Test]
    public function body_includes_customer_type_label_when_present(): void
    {
        $submission = $this->createSubmission(customerType: CustomerType::Nhs);

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Customer Type:</strong> NHS', $command->htmlBody);
    }

    #[Test]
    public function body_includes_order_number_when_present(): void
    {
        $submission = $this->createSubmission(orderNumber: 'ORD-12345');

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Order Number:</strong> ORD-12345', $command->htmlBody);
    }

    #[Test]
    public function body_includes_delivery_postcode_when_present(): void
    {
        $submission = $this->createSubmission(deliveryPostcode: 'SW1A 1AA');

        $command = $this->transform($submission);

        self::assertStringContainsString('<strong>Delivery Postcode:</strong> SW1A 1AA', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_ip_address(): void
    {
        $submission = $this->createSubmission(ipAddress: '192.168.1.100');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('192.168.1.100', $command->htmlBody);
        self::assertStringNotContainsString('IP', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_gclid(): void
    {
        $submission = $this->createSubmissionWithAttribution(gclid: 'CNHz5eD_8pkCFRCdnAodzniYQg');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('CNHz5eD_8pkCFRCdnAodzniYQg', $command->htmlBody);
        self::assertStringNotContainsString('gclid', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_msclkid(): void
    {
        $submission = $this->createSubmissionWithAttribution(msclkid: 'cdd4afcccb1c9a4cad9544dd7e5006d5-1');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('cdd4afcccb1c9a4cad9544dd7e5006d5-1', $command->htmlBody);
        self::assertStringNotContainsString('msclkid', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_fbclid(): void
    {
        $submission = $this->createSubmissionWithAttribution(fbclid: 'FBCLID123456');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('FBCLID123456', $command->htmlBody);
        self::assertStringNotContainsString('fbclid', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_utm_parameters(): void
    {
        $submission = $this->createSubmissionWithAttribution(
            utmSource: 'google',
            utmCampaign: 'spring_sale',
        );

        $command = $this->transform($submission);

        self::assertStringNotContainsString('utm', $command->htmlBody);
        self::assertStringNotContainsString('google', $command->htmlBody);
        self::assertStringNotContainsString('spring_sale', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_user_agent(): void
    {
        $submission = $this->createSubmission(userAgent: 'Mozilla/5.0 Chrome/120');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('Mozilla', $command->htmlBody);
        self::assertStringNotContainsString('Chrome', $command->htmlBody);
        self::assertStringNotContainsString('User Agent', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_page_url(): void
    {
        $submission = $this->createSubmission(pageUrl: 'https://alzproducts.co.uk/contact');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('alzproducts.co.uk/contact', $command->htmlBody);
    }

    #[Test]
    public function body_excludes_referrer_url(): void
    {
        $submission = $this->createSubmission(referrerUrl: 'https://google.com/search');

        $command = $this->transform($submission);

        self::assertStringNotContainsString('google.com/search', $command->htmlBody);
        self::assertStringNotContainsString('Referrer', $command->htmlBody);
    }

    #[Test]
    public function tags_always_include_web_form(): void
    {
        $submission = $this->createSubmission();

        $command = $this->transform($submission);

        $tagNames = \array_map(static fn($tag) => $tag->name, $command->tags);
        self::assertContains('web-form', $tagNames);
    }

    #[Test]
    public function tags_include_reason_tag(): void
    {
        $submission = $this->createSubmission(reason: ContactReason::QuotationRequest);

        $command = $this->transform($submission);

        $tagNames = \array_map(static fn($tag) => $tag->name, $command->tags);
        self::assertContains('quote-request', $tagNames);
    }

    #[Test]
    public function tags_has_exactly_two_tags(): void
    {
        $submission = $this->createSubmission();

        $command = $this->transform($submission);

        self::assertCount(2, $command->tags);
    }

    #[Test]
    public function the_ticket_ends_with_the_form_reference(): void
    {
        $submission = $this->createSubmission(message: 'Hello', orderNumber: 'ORD-1');

        self::assertStringEndsWith("\nForm reference: 0b7e4c1a5d2f4e8b9a637c1d2e3f4a5b", $this->transform($submission)->htmlBody);
    }

    #[Test]
    public function transform_creates_complete_command_with_all_fields(): void
    {
        $product = new SelectedProduct(
            productId: IntId::from(98765),
            sku: 'FULL-TEST',
            title: 'Complete Test Product',
            price: Money::exclusive(99.99),
            url: 'https://example.com/product/full-test',
            source: ProductSource::RecentlyViewed,
        );

        $submission = $this->createSubmission(
            name: 'Test Customer',
            email: 'test@example.com',
            reason: ContactReason::MyOrderDelivery,
            message: 'Where is my delivery?',
            phone: '+44 123 456 7890',
            customerType: CustomerType::CareHome,
            orderNumber: 'ORD-999',
            deliveryPostcode: 'AB1 2CD',
            product: $product,
            quantity: 3,
        );

        $command = $this->transform($submission);

        self::assertSame('test@example.com', $command->email);
        self::assertSame('Test Customer', $command->name);
        self::assertSame('[My Order - Delivery] Contact Us Form', $command->subject);
        self::assertSame('+44 123 456 7890', $command->phone);

        self::assertStringContainsString('<strong>Name:</strong> Test Customer', $command->htmlBody);
        self::assertStringContainsString('<strong>Email:</strong> test@example.com', $command->htmlBody);
        self::assertStringContainsString('<strong>Phone:</strong> +44 123 456 7890', $command->htmlBody);

        self::assertStringContainsString('Where is my delivery?', $command->htmlBody);
        self::assertStringContainsString('<strong>Product:</strong> <a href="https://example.com/product/full-test">Complete Test Product</a> - FULL-TEST', $command->htmlBody);
        self::assertStringContainsString('<strong>Price (excl VAT):</strong> 99.99', $command->htmlBody);
        self::assertStringContainsString('<strong>Quantity:</strong> 3', $command->htmlBody);
        self::assertStringContainsString('<strong>Customer Type:</strong> Care Home', $command->htmlBody);
        self::assertStringContainsString('<strong>Order Number:</strong> ORD-999', $command->htmlBody);
        self::assertStringContainsString('<strong>Delivery Postcode:</strong> AB1 2CD', $command->htmlBody);

        $tagNames = \array_map(static fn($tag) => $tag->name, $command->tags);
        self::assertSame(['web-form', 'order-delivery'], $tagNames);
    }

    private function transform(ContactSubmission $submission): CreateCustomerConversationCommand
    {
        return $this->transformer->transform($submission, FormReference::fromSubmissionId(self::SUBMISSION_ID));
    }

    private function createSubmission(
        string $name = 'Test User',
        string $email = 'test@example.com',
        ContactReason $reason = ContactReason::Other,
        string $message = 'Test message',
        ?string $phone = null,
        ?CustomerType $customerType = null,
        ?string $orderNumber = null,
        ?string $deliveryPostcode = null,
        ?SelectedProduct $product = null,
        string $ipAddress = '127.0.0.1',
        ?string $pageUrl = null,
        ?string $referrerUrl = null,
        ?string $userAgent = null,
        ?int $quantity = null,
    ): ContactSubmission {
        $form = new ContactFormData(
            name: $name,
            email: $email,
            reason: $reason,
            message: $message,
            phone: $phone,
            customerType: $customerType,
            orderNumber: $orderNumber,
            deliveryPostcode: $deliveryPostcode,
            quantity: $quantity,
        );

        $context = new SubmissionContext(
            clientTimestamp: new DateTimeImmutable('2024-01-15 10:00:00'),
            ipAddress: $ipAddress,
            pageUrl: $pageUrl,
            referrerUrl: $referrerUrl,
            userAgent: $userAgent,
        );

        return new ContactSubmission(
            form: $form,
            consent: ConsentStatus::denied(),
            attribution: MarketingAttribution::empty(),
            context: $context,
            product: $product,
        );
    }

    private function createSubmissionWithAttribution(
        ?string $gclid = null,
        ?string $gclsrc = null,
        ?string $wbraid = null,
        ?string $gbraid = null,
        ?string $msclkid = null,
        ?string $fbclid = null,
        ?string $utmSource = null,
        ?string $utmMedium = null,
        ?string $utmCampaign = null,
        ?string $utmContent = null,
        ?string $utmTerm = null,
    ): ContactSubmission {
        $form = new ContactFormData(
            name: 'Test User',
            email: 'test@example.com',
            reason: ContactReason::Other,
            message: 'Test message',
        );

        $attribution = new MarketingAttribution(
            gclid: $gclid,
            gclsrc: $gclsrc,
            wbraid: $wbraid,
            gbraid: $gbraid,
            msclkid: $msclkid,
            fbclid: $fbclid,
            utmSource: $utmSource,
            utmMedium: $utmMedium,
            utmCampaign: $utmCampaign,
            utmContent: $utmContent,
            utmTerm: $utmTerm,
        );

        $context = new SubmissionContext(
            clientTimestamp: new DateTimeImmutable('2024-01-15 10:00:00'),
            ipAddress: '127.0.0.1',
        );

        return new ContactSubmission(
            form: $form,
            consent: ConsentStatus::denied(),
            attribution: $attribution,
            context: $context,
        );
    }
}
