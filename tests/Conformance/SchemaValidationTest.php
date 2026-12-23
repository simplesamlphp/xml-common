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
    private const string FIXTURE_DIR = __DIR__ . '/../resources/xml/conformance';

    private const string SCHEMA_PATH = self::FIXTURE_DIR . '/order.xsd';


    protected function tearDown(): void
    {
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        parent::tearDown();
    }


    /**
     * @param non-empty-string $fixture
     */
    #[DataProvider('provideValidOrders')]
    public function testSchemaValidationAcceptsValidDocuments(string $fixture): void
    {
        $doc = DOMDocumentFactory::fromFile($fixture);
        $errors = $this->validateWithSchema($doc, self::SCHEMA_PATH);

        $this->assertSame([], $errors);
    }


    /**
     * @return array<string, array{0: non-empty-string}>
     */
    public static function provideValidOrders(): array
    {
        return [
            'minimal valid order' => [self::fixturePath('order-valid-minimal.xml')],
            'prefixed valid order' => [self::fixturePath('order-valid-prefixed.xml')],
            'valid occurrence, nil, and identity constraints' => [
                self::fixturePath('order-valid-occurrences-nil-identities.xml'),
            ],
            'nillable element with xsi:nil false can contain text' => [
                self::fixturePath('order-valid-nil-false.xml'),
            ],
        ];
    }


    /**
     * @param non-empty-string $fixture
     */
    #[DataProvider('provideInvalidOrders')]
    public function testSchemaValidationRejectsInvalidDocuments(string $fixture): void
    {
        $doc = DOMDocumentFactory::fromFile($fixture);
        $errors = $this->validateWithSchema($doc, self::SCHEMA_PATH);

        $this->assertNotEmpty($errors);
    }


    /**
     * @return array<string, array{0: non-empty-string}>
     */
    public static function provideInvalidOrders(): array
    {
        return [
            'missing required attribute' => [self::fixturePath('order-invalid-missing-currency.xml')],
            'non-positive quantity' => [self::fixturePath('order-invalid-nonpositive-quantity.xml')],
            'wrong element order' => [self::fixturePath('order-invalid-element-order.xml')],
            'wrong target namespace' => [self::fixturePath('order-invalid-target-namespace.xml')],
            'Tags must contain at least one Tag' => [self::fixturePath('order-invalid-empty-tags.xml')],
            'Tags cannot exceed maxOccurs' => [self::fixturePath('order-invalid-too-many-tags.xml')],
            'nilled element must be empty' => [
                self::fixturePath('order-invalid-nilled-comment-content.xml'),
            ],
            'non-nillable element cannot be nilled' => [
                self::fixturePath('order-invalid-nil-code.xml'),
            ],
            'duplicate key is rejected' => [self::fixturePath('order-invalid-duplicate-item-key.xml')],
            'key reference must resolve' => [
                self::fixturePath('order-invalid-dangling-item-reference.xml'),
            ],
        ];
    }


    public function testSchemaValidationRestoresLibxmlInternalErrorMode(): void
    {
        $validDoc = DOMDocumentFactory::fromFile(self::fixturePath('order-valid-minimal.xml'));
        $invalidDoc = DOMDocumentFactory::fromFile(self::fixturePath('order-invalid-nonpositive-quantity.xml'));
        $previousMode = libxml_use_internal_errors();

        try {
            foreach ([false, true] as $internalErrors) {
                libxml_use_internal_errors($internalErrors);

                $this->validateWithSchema($validDoc, self::SCHEMA_PATH);
                $this->assertSame($internalErrors, libxml_use_internal_errors());

                $this->validateWithSchema($invalidDoc, self::SCHEMA_PATH);
                $this->assertSame($internalErrors, libxml_use_internal_errors());
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousMode);
        }
    }


    /**
     * @param non-empty-string $filename
     * @return non-empty-string
     */
    private static function fixturePath(string $filename): string
    {
        return self::FIXTURE_DIR . '/' . $filename;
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
