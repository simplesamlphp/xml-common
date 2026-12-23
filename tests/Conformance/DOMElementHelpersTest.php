<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML\Conformance;

use Dom;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\DOMDocumentFactory;

final class DOMElementHelpersTest extends TestCase
{
    private const string FIXTURE_DIR = __DIR__ . '/../resources/xml/conformance';


    public function testChildElementLookupAndAttributeExtraction(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/dom-element-helpers.xml');
        $root = $doc->documentElement;
        $this->assertInstanceOf(Dom\Element::class, $root);

        $this->assertSame('2.0', $root->getAttribute('version'));
        $this->assertSame('urn:example:ns', $root->lookupNamespaceURI(null));
        $this->assertSame('http://www.w3.org/2001/XMLSchema-instance', $root->lookupNamespaceURI('xsi'));

        $metaNodes = $root->getElementsByTagNameNS('urn:example:ns', 'meta');
        $this->assertCount(2, $metaNodes);
        $this->assertSame('prod', $metaNodes->item(0)?->textContent);
        $this->assertSame('eu-west', $metaNodes->item(1)?->textContent);
    }


    public function testCanonicalizationPreservesEquivalentElementStructure(): void
    {
        $a = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/canonicalization-a.xml');
        $b = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/canonicalization-b.xml');

        $this->assertSame(
            $a->documentElement?->C14N(),
            $b->documentElement?->C14N(),
        );
    }
}
