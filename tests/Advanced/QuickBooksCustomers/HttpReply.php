<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

use XMLWriter;

final readonly class HttpReply
{
    private const string XML_NAMESPACE = 'http://schema.intuit.com/finance/v3';

    /**
     * @param int $status 0 when no answer came back in time
     */
    private function __construct(
        public int $status,
        public string $body,
    ) {}

    public static function timedOut(): self
    {
        return new self(0, '');
    }

    public static function unavailable(): self
    {
        return self::failure(503, 'SystemFault', '10000', 'Service unavailable');
    }

    public static function refused(string $code, string $message): self
    {
        return self::failure(400, 'ValidationFault', $code, $message);
    }

    /**
     * @param list<NameHolder> $rows
     */
    public static function found(array $rows): self
    {
        return self::xml(200, static function (XMLWriter $xml) use ($rows): void {
            $xml->startElement('QueryResponse');
            foreach ($rows as $row) {
                self::writeCustomer($xml, $row);
            }
            $xml->endElement();
        });
    }

    public static function created(NameHolder $customer): self
    {
        return self::xml(200, static fn(XMLWriter $xml) => self::writeCustomer($xml, $customer));
    }

    private static function failure(int $status, string $type, string $code, string $message): self
    {
        return self::xml($status, static function (XMLWriter $xml) use ($type, $code, $message): void {
            $xml->startElement('Fault');
            $xml->writeAttribute('type', $type);
            $xml->startElement('Error');
            $xml->writeAttribute('code', $code);
            $xml->writeElement('Message', $message);
            $xml->endElement();
            $xml->endElement();
        });
    }

    /**
     * @param-immediately-invoked-callable $content
     *
     * @param callable(XMLWriter): void $content
     */
    private static function xml(int $status, callable $content): self
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('IntuitResponse');
        $xml->writeAttribute('xmlns', self::XML_NAMESPACE);
        $content($xml);
        $xml->endElement();
        $xml->endDocument();

        return new self($status, $xml->outputMemory());
    }

    private static function writeCustomer(XMLWriter $xml, NameHolder $customer): void
    {
        $xml->startElement('Customer');
        $xml->writeElement('Id', $customer->id);
        $xml->writeElement('DisplayName', $customer->displayName);
        $xml->writeElement('Active', $customer->kind === HolderKind::ActiveCustomer ? 'true' : 'false');
        $xml->endElement();
    }
}
