<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML\Conformance;

use Dom;
use LibXMLError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\DOMDocumentFactory;

final class SchemaValidationTest extends TestCase
{
    private const string SCHEMA_XSD = <<<'XSD'
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"
           targetNamespace="urn:example:order:1"
           xmlns="urn:example:order:1"
           elementFormDefault="qualified">
  <xs:element name="Order">
    <xs:complexType>
      <xs:sequence>
        <xs:element name="Id" type="xs:string"/>
        <xs:element name="Quantity" type="xs:positiveInteger"/>
      </xs:sequence>
      <xs:attribute name="currency" type="xs:string" use="required"/>
    </xs:complexType>
  </xs:element>
</xs:schema>
XSD;


    private string $schemaPath;


    protected function setUp(): void
    {
        parent::setUp();

        $path = tempnam(sys_get_temp_dir(), 'xsd_');
        $this->assertNotFalse($path);
        file_put_contents($path, self::SCHEMA_XSD);
        $this->schemaPath = $path;
    }


    protected function tearDown(): void
    {
        if (is_file($this->schemaPath)) {
            unlink($this->schemaPath);
        }

        libxml_clear_errors();
        libxml_use_internal_errors(false);

        parent::tearDown();
    }


    /**
     * @param non-empty-string $xml
     */
    #[DataProvider('provideValidOrders')]
    public function testSchemaValidationAcceptsValidDocuments(string $xml): void
    {
        $doc = DOMDocumentFactory::fromString($xml);
        $errors = $this->validateWithSchema($doc, $this->schemaPath);

        $this->assertSame([], $errors);
    }


    /**
     * @return array<string, array{0: string}>
     */
    public static function provideValidOrders(): array
    {
        return [
            // @phpcs:disable Generic.Files.LineLength.TooLong
            'minimal valid order' => [
                '<Order xmlns="urn:example:order:1" currency="EUR"><Id>ORD-1</Id><Quantity>3</Quantity></Order>',
            ],
            'prefixed valid order' => [
                '<o:Order xmlns:o="urn:example:order:1" currency="USD"><o:Id>ORD-2</o:Id><o:Quantity>1</o:Quantity></o:Order>',
            ],
            // @phpcs:enable
        ];
    }


    /**
     * @param non-empty-string $xml
     */
    #[DataProvider('provideInvalidOrders')]
    public function testSchemaValidationRejectsInvalidDocuments(string $xml): void
    {
        $doc = DOMDocumentFactory::fromString($xml);
        $errors = $this->validateWithSchema($doc, $this->schemaPath);

        $this->assertNotEmpty($errors);
    }


    /**
     * @return array<string, array{0: string}>
     */
    public static function provideInvalidOrders(): array
    {
        return [
            'missing required attribute' => [
                '<Order xmlns="urn:example:order:1"><Id>ORD-3</Id><Quantity>1</Quantity></Order>',
            ],
            'non-positive quantity' => [
                '<Order xmlns="urn:example:order:1" currency="EUR"><Id>ORD-4</Id><Quantity>0</Quantity></Order>',
            ],
            'wrong element order' => [
                '<Order xmlns="urn:example:order:1" currency="EUR"><Quantity>2</Quantity><Id>ORD-5</Id></Order>',
            ],
            'wrong target namespace' => [
                '<Order xmlns="urn:example:other" currency="EUR"><Id>ORD-6</Id><Quantity>2</Quantity></Order>',
            ],
        ];
    }


    /**
     * @return list<\LibXMLError>
     */
    private function validateWithSchema(Dom\XMLDocument $doc, string $schemaPath): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $valid = $doc->schemaValidate($schemaPath);
        $errors = libxml_get_errors();

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($valid && $errors === []) {
            return [];
        }

        return $errors !== [] ? $errors : [new LibXMLError()];
    }
}
