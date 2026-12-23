<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML\Conformance;

use Dom;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\DOMDocumentFactory;

final class NamespaceRedeclarationTest extends TestCase
{
    private const string FIXTURE_DIR = __DIR__ . '/../resources/xml/conformance';


    public function testPrefixCanBeShadowedInNestedScopeWithoutLeaking(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/namespace-prefix-shadowing.xml');
        $xpath = new Dom\XPath($doc);
        $xpath->registerNamespace('ns1', 'urn:example:ns1');
        $xpath->registerNamespace('ns2', 'urn:example:ns2');

        $outer = $xpath->query('/ns1:root/ns1:outer');
        $inner = $xpath->query('/ns1:root/ns2:scope/ns2:inner');
        $after = $xpath->query('/ns1:root/ns1:after');

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNotFalse($outer);
        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNotFalse($inner);
        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNotFalse($after);
        $this->assertCount(1, $outer);
        $this->assertCount(1, $inner);
        $this->assertCount(1, $after);

        // negative tests
        $leakedScope = $xpath->query('/ns1:root/ns1:scope');
        $leakedInner = $xpath->query('/ns1:root/ns2:scope/ns1:inner');

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNotFalse($leakedScope);
        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertNotFalse($leakedInner);
        $this->assertCount(0, $leakedScope);
        $this->assertCount(0, $leakedInner);
    }


    public function testDefaultNamespaceCanBeOverriddenAndRestored(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/namespace-default-override.xml');
        $root = $doc->documentElement;
        $this->assertNotNull($root);

        $payload = $root->getElementsByTagNameNS('urn:example:payload', 'Payload')->item(0);
        $footer = $root->getElementsByTagNameNS('urn:example:env', 'Footer')->item(0);

        $this->assertNotNull($payload);
        $this->assertNotNull($footer);
        $this->assertSame('urn:example:payload', $payload->namespaceURI);
        $this->assertSame('urn:example:env', $footer->namespaceURI);
    }


    public function testEmptyDefaultNamespaceUndeclaration(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/namespace-default-undeclaration.xml');
        $wrapper = $doc->documentElement;
        $this->assertNotNull($wrapper);

        $plain = $wrapper->firstElementChild;
        $this->assertNotNull($plain);
        $this->assertSame('Plain', $plain->localName);
        $this->assertNull($plain->namespaceURI);
    }


    public function testDefaultNamespaceDoesNotApplyToAttributesAndShadowedPrefixDoes(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/namespace-attribute-scopes.xml');
        $root = $doc->documentElement;
        $this->assertNotNull($root);

        $plainAttribute = $root->getAttributeNodeNS(null, 'plain');
        $outerAttribute = $root->getAttributeNodeNS('urn:example:outer', 'qualified');
        $scope = $root->firstElementChild;
        $this->assertNotNull($plainAttribute);
        $this->assertNotNull($outerAttribute);
        $this->assertNotNull($scope);

        $scopePlainAttribute = $scope->getAttributeNodeNS(null, 'plain');
        $innerAttribute = $scope->getAttributeNodeNS('urn:example:inner', 'qualified');
        $this->assertNotNull($scopePlainAttribute);
        $this->assertNotNull($innerAttribute);

        $this->assertSame('urn:example:default', $root->namespaceURI);
        $this->assertNull($plainAttribute->namespaceURI);
        $this->assertSame('urn:example:outer', $outerAttribute->namespaceURI);
        $this->assertNull($scopePlainAttribute->namespaceURI);
        $this->assertSame('urn:example:inner', $innerAttribute->namespaceURI);
        $this->assertNull($scope->getAttributeNodeNS('urn:example:outer', 'qualified'));
    }
}
