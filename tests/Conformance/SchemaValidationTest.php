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
           xmlns:tns="urn:example:order:1"
           elementFormDefault="qualified">
  <xs:element name="Order">
    <xs:complexType>
      <xs:sequence>
        <xs:element name="Id" type="xs:string"/>
        <xs:element name="Quantity" type="xs:positiveInteger"/>
        <xs:element name="Tags" minOccurs="0">
          <xs:complexType>
            <xs:sequence>
              <xs:element name="Tag" type="xs:string" minOccurs="1" maxOccurs="2"/>
            </xs:sequence>
          </xs:complexType>
        </xs:element>
        <xs:element name="Comment" type="xs:string" nillable="true" minOccurs="0"/>
        <xs:element name="Code" type="xs:string" nillable="false" minOccurs="0"/>
        <xs:element name="Items" minOccurs="0">
          <xs:complexType>
            <xs:sequence>
              <xs:element name="Item" minOccurs="1" maxOccurs="unbounded">
                <xs:complexType>
                  <xs:attribute name="sku" type="xs:string" use="required"/>
                </xs:complexType>
              </xs:element>
            </xs:sequence>
          </xs:complexType>
        </xs:element>
        <xs:element name="References" minOccurs="0">
          <xs:complexType>
            <xs:sequence>
              <xs:element name="Reference" type="xs:string" minOccurs="0" maxOccurs="unbounded"/>
            </xs:sequence>
          </xs:complexType>
        </xs:element>
      </xs:sequence>
      <xs:attribute name="currency" type="xs:string" use="required"/>
    </xs:complexType>
    <xs:key name="itemSku">
      <xs:selector xpath="tns:Items/tns:Item"/>
      <xs:field xpath="@sku"/>
    </xs:key>
    <xs:keyref name="itemReference" refer="tns:itemSku">
      <xs:selector xpath="tns:References/tns:Reference"/>
      <xs:field xpath="."/>
    </xs:keyref>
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
            'valid occurrence, nil, and identity constraints' => [
                <<<'XML'
<Order xmlns="urn:example:order:1"
       xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       currency="EUR">
  <Id>ORD-7</Id>
  <Quantity>1</Quantity>
  <Tags><Tag>priority</Tag><Tag>fragile</Tag></Tags>
  <Comment xsi:nil="true"/>
  <Code>active</Code>
  <Items><Item sku="A"/><Item sku="B"/></Items>
  <References><Reference>A</Reference><Reference>B</Reference></References>
</Order>
XML,
            ],
            'nillable element with xsi:nil false can contain text' => [
                <<<'XML'
<Order xmlns="urn:example:order:1"
       xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       currency="EUR">
  <Id>ORD-16</Id><Quantity>1</Quantity><Comment xsi:nil="false">active</Comment>
</Order>
XML,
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
            'Tags must contain at least one Tag' => [
                <<<'XML'
<Order xmlns="urn:example:order:1" currency="EUR">
  <Id>ORD-8</Id><Quantity>1</Quantity><Tags/>
</Order>
XML,
            ],
            'Tags cannot exceed maxOccurs' => [
                <<<'XML'
<Order xmlns="urn:example:order:1" currency="EUR">
  <Id>ORD-9</Id><Quantity>1</Quantity>
  <Tags><Tag>a</Tag><Tag>b</Tag><Tag>c</Tag></Tags>
</Order>
XML,
            ],
            'nilled element must be empty' => [
                <<<'XML'
<Order xmlns="urn:example:order:1"
       xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       currency="EUR">
  <Id>ORD-10</Id><Quantity>1</Quantity><Comment xsi:nil="true">text</Comment>
</Order>
XML,
            ],
            'non-nillable element cannot be nilled' => [
                <<<'XML'
<Order xmlns="urn:example:order:1"
       xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       currency="EUR">
  <Id>ORD-11</Id><Quantity>1</Quantity><Code xsi:nil="true"/>
</Order>
XML,
            ],
            'duplicate key is rejected' => [
                <<<'XML'
<Order xmlns="urn:example:order:1" currency="EUR">
  <Id>ORD-12</Id><Quantity>1</Quantity>
  <Items><Item sku="A"/><Item sku="A"/></Items>
</Order>
XML,
            ],
            'key reference must resolve' => [
                <<<'XML'
<Order xmlns="urn:example:order:1" currency="EUR">
  <Id>ORD-13</Id><Quantity>1</Quantity>
  <Items><Item sku="A"/></Items>
  <References><Reference>MISSING</Reference></References>
</Order>
XML,
            ],
        ];
    }


    public function testSchemaValidationRestoresLibxmlInternalErrorMode(): void
    {
        $validDoc = DOMDocumentFactory::fromString(
            '<Order xmlns="urn:example:order:1" currency="EUR"><Id>ORD-14</Id><Quantity>1</Quantity></Order>',
        );
        $invalidDoc = DOMDocumentFactory::fromString(
            '<Order xmlns="urn:example:order:1" currency="EUR"><Id>ORD-15</Id><Quantity>0</Quantity></Order>',
        );
        $previousMode = libxml_use_internal_errors();

        try {
            foreach ([false, true] as $internalErrors) {
                libxml_use_internal_errors($internalErrors);

                $this->validateWithSchema($validDoc, $this->schemaPath);
                $this->assertSame($internalErrors, libxml_use_internal_errors());

                $this->validateWithSchema($invalidDoc, $this->schemaPath);
                $this->assertSame($internalErrors, libxml_use_internal_errors());
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousMode);
        }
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
