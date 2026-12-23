<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML\Conformance;

use Dom;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\DOMDocumentFactory;

final class DOMElementHelpersTest extends TestCase
{
    public function testChildElementLookupAndAttributeExtraction(): void
    {
        $xml = <<<'XML'
<root xmlns="urn:example:ns" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" version="2.0">
  <meta key="env">prod</meta>
  <meta key="region">eu-west</meta>
</root>
XML;

        $doc = DOMDocumentFactory::fromString($xml);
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
        $a = DOMDocumentFactory::fromString('<root xmlns:b="urn:b" xmlns:a="urn:a"><a:x/><b:y/></root>');
        $b = DOMDocumentFactory::fromString('<root xmlns:a="urn:a" xmlns:b="urn:b"><a:x></a:x><b:y></b:y></root>');

        $this->assertSame(
            $a->documentElement?->C14N(),
            $b->documentElement?->C14N(),
        );
    }
}
