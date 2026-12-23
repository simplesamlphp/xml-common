<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XPath;

use Dom;
use Error;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\Constants as C;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XPath\XPath;

use function libxml_clear_errors;
use function libxml_use_internal_errors;

/**
 * Tests for the SimpleSAML\XPath\XPath helper.
 */
#[CoversClass(XPath::class)]
final class XPathTest extends TestCase
{
    private const string FIXTURE_DIR = __DIR__ . '/../resources/xml/xpath';


    public function testGetXPathCachesPerDocumentAndRegistersCoreNamespaces(): void
    {
        // Doc A with an xml:space attribute to validate 'xml' prefix usage works
        $docA = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/core-xml-namespace.xml');

        // Doc B is different
        $docB = DOMDocumentFactory::fromString('<another><node/></another>');

        $xpA1 = XPath::getXPath($docA);
        $xpA2 = XPath::getXPath($docA);
        $xpB = XPath::getXPath($docB);

        // Cached instance reused per same document
        $this->assertSame($xpA1, $xpA2);
        // Different document => different DOMXPath instance
        $this->assertNotSame($xpA1, $xpB);

        // 'xml' prefix registered: query should be valid and return xml:space attribute
        $rootA = $docA->documentElement;
        $this->assertInstanceOf(Dom\Element::class, $rootA);
        $attrs = XPath::xpQuery($rootA, '@xml:space', $xpA1);
        $this->assertCount(1, $attrs);
        $this->assertSame('preserve', $attrs[0]->nodeValue);
    }


    public function testAncestorNamespaceRegistrationAllowsCustomPrefixes(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/ancestor-prefix-declaration.xml');

        // Use a deep context node to ensure ancestor-walk picks up xmlns:foo from root
        $context = $doc->getElementsByTagName('b')->item(0);
        $this->assertInstanceOf(Dom\Element::class, $context);

        $xp = XPath::getXPath($context);

        $nodes = XPath::xpQuery($context, 'foo:item', $xp);
        $this->assertCount(1, $nodes);
        $this->assertSame('ok', $nodes[0]->textContent);
    }


    public function testXpQueryThrowsOnMalformedExpression(): void
    {
        $doc = DOMDocumentFactory::fromString('<root><x/></root>');
        $xp = XPath::getXPath($doc);

        // If xpQuery throws a specific exception, put that class here instead of Throwable.
        $this->expectException(Error::class);
        // Keep message assertion resilient to libxml version differences.
        $this->expectExceptionMessage('Could not evaluate XPath expression');

        // Malformed XPath: missing closing bracket
        $root = $doc->documentElement;
        $this->assertInstanceOf(Dom\Element::class, $root);

        // Avoid emitting a PHP warning; let xpQuery surface it as an exception.
        libxml_use_internal_errors(true);
        try {
            XPath::xpQuery($root, '//*[', $xp);
        } finally {
            $errors = libxml_get_errors();
            self::assertCount(1, $errors);
            self::assertEquals("Invalid expression\n", $errors[0]->message);
            libxml_clear_errors();
            libxml_use_internal_errors(false);
        }
    }


    public function testXmlnsDetectionRegistersPrefixedNamespace(): void
    {
        // This XML ensures we hit the detection branch and pass the second guard:
        // - xmlns:foo="urn:two" should be detected and registered
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/context-prefix-declaration.xml');

        $context = $doc->getElementsByTagName('ctx')->item(0);
        $this->assertInstanceOf(Dom\Element::class, $context);

        $xp = XPath::getXPath($context);

        // Passing the guards should register 'foo' so this resolves
        $nodes = XPath::xpQuery($context, 'foo:item', $xp);
        $this->assertCount(1, $nodes);
        $this->assertSame('ok', $nodes[0]->textContent);
    }


    public function testNormalizationFromTextNode(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/text-context.xml');

        $item = $doc->getElementsByTagNameNS('https://example.org/foo', 'item')->item(0);
        $this->assertInstanceOf(Dom\Element::class, $item);

        $text = $item->firstChild; // Dom\Text node inside <foo:item>
        $this->assertInstanceOf(Dom\Text::class, $text);

        // getXPath should handle a non-element node, normalize to the nearest element ancestor,
        // and register the 'foo' namespace so a prefixed query works.
        $xp = XPath::getXPath($text);

        $nodes = XPath::xpQuery($text, 'ancestor::foo:item', $xp);
        $this->assertCount(1, $nodes);
        $this->assertSame('ok', $nodes[0]->textContent);
    }


    public function testNormalizationFromAttributeNode(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/attribute-context.xml');

        $elt = $doc->getElementsByTagNameNS('urn:bar', 'elt')->item(0);
        $this->assertInstanceOf(Dom\Element::class, $elt);

        $attr = $elt->getAttributeNodeNS('urn:bar', 'attr');
        /** @var \Dom\Attr $attr */

        // getXPath should normalize from \Dom\Attr to the element and ensure 'bar' is registered.
        $xp = XPath::getXPath($attr);

        $nodes = XPath::xpQuery($attr, 'ancestor::bar:elt', $xp);
        $this->assertCount(1, $nodes);

        // Ensure we have an element before calling element-only methods.
        $this->assertInstanceOf(Dom\Element::class, $nodes[0]);
        /** @var \Dom\Element $el */
        $el = $nodes[0];
        $this->assertSame('v', $el->getAttributeNS('urn:bar', 'attr'));
    }


    public function testSkipsDefaultNamespaceDeclarationDoesNotCreateUsableXmlnsPrefix(): void
    {
        // Default namespace present; no prefixed declaration.
        // The guard should skip registering 'xmlns' as a usable prefix.
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/default-namespace.xml');

        $context = $doc->documentElement?->getElementsByTagName('b')->item(0);
        $this->assertInstanceOf(Dom\Element::class, $context);

        $xp = XPath::getXPath($context);

        // Using 'xmlns' as a prefix should fail because the code skips binding it.
        libxml_use_internal_errors(true);
        try {
            $this->expectException(Error::class);
            // The XPath helper wraps libxml errors into a generic message:
            $this->expectExceptionMessage('Could not evaluate XPath expression');
            XPath::xpQuery($context, 'xmlns:b', $xp);
        } finally {
            $errors = libxml_get_errors();
            $this->assertStringStartsWith("Undefined namespace prefix", $errors[0]->message);
            libxml_clear_errors();
            libxml_use_internal_errors(false);
        }
    }


    public function testSkipsEmptyUriNamespaceDeclaration(): void
    {
        // An empty-URI namespace declaration must be ignored by the guard ($uri === '').
        // Attempting to use the 'empty' prefix should fail because it wasn't registered.
        libxml_use_internal_errors(true);
        try {
            $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/empty-prefix-namespace.xml');
            $context = $doc->getElementsByTagName('child')->item(0);
            $this->assertInstanceOf(Dom\Element::class, $context);

            $xp = XPath::getXPath($context);
            $this->expectException(Error::class);
            // The XPath helper wraps libxml errors into a generic message:
            $this->expectExceptionMessage('Could not evaluate XPath expression');
            XPath::xpQuery($context, 'empty:whatever', $xp);
        } finally {
            $errors = libxml_get_errors();
            $this->assertEquals("xmlns:empty: Empty XML namespace is not allowed\n", $errors[0]->message);
            $this->assertStringStartsWith("Undefined namespace prefix", $errors[1]->message);
            libxml_clear_errors();
            libxml_use_internal_errors(false);
        }
    }


    public function testXmlnsPrefixedDeclarationRegistersNamespaceViaAttributeBranch(): void
    {
        // Build DOM programmatically to ensure xmlns:foo exists as attribute.
        $doc = DOMDocumentFactory::create();
        $root = $doc->createElement('root');
        $doc->appendChild($root);

        // Add xmlns:foo on the root (attribute-branch should detect and register)
        $root->setAttributeNS(C::NS_XMLNS, 'xmlns:foo', 'https://example.org/foo');

        // Deep subtree that uses foo prefix but the context node itself is unprefixed
        $ctx = $doc->createElement('ctx');
        $root->appendChild($ctx);

        $fooItem = $doc->createElementNS('https://example.org/foo', 'foo:item');
        $fooItem->textContent = 'ok';
        $ctx->appendChild($fooItem);

        // Use the unprefixed context to ensure ancestor-walk is required.
        $xp = XPath::getXPath($ctx);
        $nodes = XPath::xpQuery($ctx, 'foo:item', $xp);

        // If attribute-branch registered 'foo', the query resolves.
        $this->assertCount(1, $nodes);
        $this->assertSame('ok', $nodes[0]->textContent);
    }


    /**
     * Provides relative file paths for the two XML variants.
     *
     * @return array<string, array{0: string}>
     */
    public static function xmlVariantsProviderForTopLevelSlatePerson(): array
    {
        $base = dirname(__FILE__, 3) . '/tests/resources/xml';

        return [
            "Ancestor-declared 'slate'; top-level person AFTER attributes" => [
                $base . '/success_response_a.xml',
                false,
                false,
            ],
            "Ancestor-declared 'slate'; top-level person BEFORE attributes" => [
                $base . '/success_response_b.xml',
                false,
                false,
            ],
            "Descendant-only 'slate'; no ancestor binding (fails without autoregister)" => [
                $base . '/success_response_c.xml',
                false,
                true,
            ],
            "Descendant-only 'slate'; no ancestor binding (succeeds with autoregister)" => [
                $base . '/success_response_c.xml',
                true,
                false,
            ],
        ];
    }


    /**
     * Ensure that absolute XPath '/foo:serviceResponse/foo:authenticationSuccess/slate:person'
     * finds the same top-level slate:person regardless of whether it appears before or after
     * cas:attributes in the document, even when the slate prefix is only declared on the element itself.
     *
     * @param non-empty-string $filePath
     */
    #[DataProvider('xmlVariantsProviderForTopLevelSlatePerson')]
    public function testAbsoluteXPathFindsTopLevelSlatePerson(
        string $filePath,
        bool $autoregister,
        bool $shouldFail,
    ): void {
        $doc = DOMDocumentFactory::fromFile($filePath);

        $fooNs = 'https://example.org/foo';
        /** @var \Dom\Element|null $attributesNode */
        $attributesNode = $doc->getElementsByTagNameNS($fooNs, 'attributes')->item(0);
        $this->assertNotNull($attributesNode, 'Attributes element not found');

        $xp = XPath::getXPath($attributesNode, $autoregister);
        $query = '/foo:serviceResponse/foo:authenticationSuccess/slate:person';

        if ($shouldFail) {
            libxml_use_internal_errors(true);
            try {
                $this->expectException(Error::class);
                $this->expectExceptionMessage('Could not evaluate XPath expression');
                XPath::xpQuery($attributesNode, $query, $xp);
            } finally {
                $errors = libxml_get_errors();
                $this->assertNotEmpty($errors);
                $this->assertStringStartsWith("Undefined namespace prefix", $errors[0]->message);
                libxml_clear_errors();
                libxml_use_internal_errors(false);
            }
            return;
        }

        $nodes = XPath::xpQuery($attributesNode, $query, $xp);
        $this->assertCount(1, $nodes);
        $this->assertSame('12345_top', trim((string)$nodes[0]->textContent));
    }


    public function testFindElementFindsDirectChildUnprefixed(): void
    {
        $doc = DOMDocumentFactory::fromString('<root><target>t</target><other/></root>');

        $root = $doc->documentElement;
        $this->assertInstanceOf(Dom\Element::class, $root);

        $found = XPath::findElement($root, 'target');
        $this->assertInstanceOf(Dom\Element::class, $found);
        $this->assertSame('target', $found->localName);
        $this->assertSame('t', $found->textContent);
    }


    public function testFindElementFindsDirectChildWithPrefixWhenNsOnRoot(): void
    {
        $doc = DOMDocumentFactory::fromFile(self::FIXTURE_DIR . '/find-prefixed-child.xml');
        $root = $doc->documentElement;
        $this->assertInstanceOf(Dom\Element::class, $root);

        // Namespace is declared on root, so getXPath($doc) used by findElement knows 'foo'
        $found = XPath::findElement($root, 'foo:item');
        $this->assertInstanceOf(Dom\Element::class, $found);
        $this->assertSame('item', $found->localName);
        $this->assertSame('https://example.org/foo', $found->namespaceURI);
        $this->assertSame('ok', $found->textContent);
    }


    public function testFindElementReturnsFalseWhenNotFoundAndDoesNotDescend(): void
    {
        // 'target' is a grandchild; findElement should only match direct children via './name'
        $doc = DOMDocumentFactory::fromString('<root><container><target/></container></root>');

        $root = $doc->documentElement;
        $this->assertInstanceOf(Dom\Element::class, $root);

        $found = XPath::findElement($root, 'target');
        $this->assertFalse($found, 'Should return false for non-direct child');
    }
}
