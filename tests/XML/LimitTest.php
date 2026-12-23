<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML;

use Dom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XML\Exception\StructuralLimitException;
use SimpleSAML\XML\Limit\XMLLimit;
use SimpleSAML\XML\Limit\XMLLimitConfig;

use function array_fill;
use function implode;
use function str_repeat;
use function strlen;

/**
 * Class \SimpleSAML\XML\LimitTest
 *
 * @package simplesamlphp\xml-common
 */
#[CoversClass(XMLLimit::class)]
#[CoversClass(XMLLimitConfig::class)]
final class LimitTest extends TestCase
{
    /** @var \Dom\XMLDocument */
    protected static Dom\Document $smallDOM;

    protected static int $maxNode = 10;

    protected static int $maxAttribute = 10;

    protected static int $maxNsDecl = 10;

    protected static int $maxDepth = 10;

    protected static int $maxNsInScope = 10;

    /** Generous text limit so existing structural tests stay focused */
    protected static int $maxTextLen = 1024;


    /**
     */
    public static function setUpBeforeClass(): void
    {

        self::$smallDOM = DOMDocumentFactory::fromString(
            '<root xmlns:ssp="urn:x-simplesamlphp:phpunit" xmlns:ssp2="urn:x-simplesamlphp:phpunit2"'
            . ' xmlns:ssp3="urn:x-simplesamlphp:phpunit3" ssp:test1="testvalue1">'
            . '<child1 attr1="x" attr2="y" attr3="z" attr4="a" attr5="b"/>'
            . ' <child2><subchild1/></child2><child3/>'
            . ' <child4 xmlns:sspl1="urn:x-simplesamlphp:phpunit1" xmlns:sspl2="urn:x-simplesamlphp:phpunit2" '
            . ' xmlns:sspl3="urn:x-simplesamlphp:phpunit3" xmlns:sspl4="urn:x-simplesamlphp:phpunit4" '
            . '/>'
            . '</root>',
        );
    }


    private static function config(
        ?int $maxNode = null,
        ?int $maxAttribute = null,
        ?int $maxNsDecl = null,
        ?int $maxDepth = null,
        ?int $maxNsInScope = null,
        ?int $maxTextLen = null,
    ): XMLLimitConfig {
        return new XMLLimitConfig(
            $maxNode ?? self::$maxNode,
            $maxAttribute ?? self::$maxAttribute,
            $maxNsDecl ?? self::$maxNsDecl,
            $maxDepth ?? self::$maxDepth,
            $maxNsInScope ?? self::$maxNsInScope,
            $maxTextLen ?? self::$maxTextLen,
        );
    }


    /**
     */
    public function testSmallXMLGood(): void
    {
        $el = self::$smallDOM->documentElement;
        XMLLimit::flushCaches();
        XMLLimit::assertSafeXML($el, self::config());
        $this->assertIsObject($el);
    }


    public function runTestWithElementAndConfig(
        ?Dom\Element $el,
        XMLLimitConfig $config,
    ): void {
        XMLLimit::flushCaches();
        $this->expectException(StructuralLimitException::class);
        XMLLimit::assertSafeXML($el, $config);
    }


    public function testSmallXMLNodeLimit(): void
    {
        self::runTestWithElementAndConfig(
            self::$smallDOM->documentElement,
            self::config(maxNode: 4),
        );
    }


    public function testSmallXMLAttrLimit(): void
    {
        self::runTestWithElementAndConfig(
            self::$smallDOM->documentElement,
            self::config(maxAttribute: 3),
        );
    }


    public function testSmallXMLNsDeclLimit(): void
    {
        self::runTestWithElementAndConfig(
            self::$smallDOM->documentElement,
            self::config(maxNsDecl: 2),
        );
    }


    public function testSmallXMLMaxDepthLimit(): void
    {
        self::runTestWithElementAndConfig(
            self::$smallDOM->documentElement,
            self::config(maxDepth: 2),
        );
    }


    public function testSmallXMLNsInScopeLimit(): void
    {
        self::runTestWithElementAndConfig(
            self::$smallDOM->documentElement,
            self::config(maxNsInScope: 3),
        );
    }


    // -------------------------------------------------------------------------
    // maxTextLen: per text node / attribute value (not element textContent)
    // -------------------------------------------------------------------------


    /**
     * A single text node of exactly maxTextLen must be accepted.
     */
    public function testTextNodeAtMaxTextLenIsAccepted(): void
    {
        $max = 16;
        $xml = '<root>' . str_repeat('a', $max) . '</root>';
        $doc = DOMDocumentFactory::fromString($xml);

        XMLLimit::flushCaches();
        XMLLimit::assertSafeXML($doc->documentElement, self::config(maxTextLen: $max));

        $this->assertNotNull($doc->documentElement);
    }


    /**
     * A single text node longer than maxTextLen must fail.
     */
    public function testTextNodeAboveMaxTextLenIsRejected(): void
    {
        $max = 16;
        $xml = '<root>' . str_repeat('a', $max + 1) . '</root>';
        $doc = DOMDocumentFactory::fromString($xml);

        $this->runTestWithElementAndConfig(
            $doc->documentElement,
            self::config(maxTextLen: $max),
        );
    }


    /**
     * CDATA is subject to the same per-node limit as text.
     */
    public function testCdataNodeAboveMaxTextLenIsRejected(): void
    {
        $max = 16;
        $xml = '<root><![CDATA[' . str_repeat('b', $max + 1) . ']]></root>';
        $doc = DOMDocumentFactory::fromString($xml);

        $this->runTestWithElementAndConfig(
            $doc->documentElement,
            self::config(maxTextLen: $max),
        );
    }


    /**
     * An attribute value of exactly maxTextLen must be accepted.
     */
    public function testAttributeValueAtMaxTextLenIsAccepted(): void
    {
        $max = 16;
        $value = str_repeat('c', $max);
        $xml = '<root attr="' . $value . '"/>';
        $doc = DOMDocumentFactory::fromString($xml);

        XMLLimit::flushCaches();
        XMLLimit::assertSafeXML($doc->documentElement, self::config(maxTextLen: $max));

        $this->assertSame($value, $doc->documentElement?->getAttribute('attr'));
    }


    /**
     * An attribute value longer than maxTextLen must fail.
     */
    public function testAttributeValueAboveMaxTextLenIsRejected(): void
    {
        $max = 16;
        $xml = '<root attr="' . str_repeat('d', $max + 1) . '"/>';
        $doc = DOMDocumentFactory::fromString($xml);

        $this->runTestWithElementAndConfig(
            $doc->documentElement,
            self::config(maxTextLen: $max),
        );
    }


    /**
     * Many small text nodes whose *concatenated* length exceeds maxTextLen
     * must still pass when each individual node is within the limit.
     *
     * This documents intentional behaviour after stopping use of element textContent.
     */
    public function testManySmallTextNodesExceedingSumOfMaxTextLenAreAccepted(): void
    {
        $max = 10;
        // 5 text nodes of length 8 → concatenated 40 > 10, each node OK
        $chunks = array_fill(0, 5, str_repeat('e', 8));
        $xml = '<root><a>' . implode('</a><a>', $chunks) . '</a></root>';
        $doc = DOMDocumentFactory::fromString($xml);

        XMLLimit::flushCaches();
        XMLLimit::assertSafeXML(
            $doc->documentElement,
            self::config(
                maxNode: 50,
                maxTextLen: $max,
            ),
        );

        $this->assertNotNull($doc->documentElement);
        // Sanity: concatenated descendant text is larger than maxTextLen
        $this->assertGreaterThan($max, strlen((string)$doc->documentElement->textContent));
    }


    /**
     * Sibling text nodes under one parent: each under the limit → pass,
     * even if parent textContent would exceed maxTextLen.
     */
    public function testSiblingTextNodesEachUnderLimitAreAccepted(): void
    {
        $max = 10;
        // Two text nodes of 8 chars with an empty element between them so the
        // parser keeps them as separate text nodes (optional; also works with
        // mixed content).
        $xml = '<root>' . str_repeat('f', 8) . '<x/>' . str_repeat('g', 8) . '</root>';
        $doc = DOMDocumentFactory::fromString($xml);

        XMLLimit::flushCaches();
        XMLLimit::assertSafeXML(
            $doc->documentElement,
            self::config(maxNode: 20, maxTextLen: $max),
        );

        $this->assertGreaterThan($max, strlen($doc->documentElement->textContent ?? ''));
    }


    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function oversizedTextProvider(): array
    {
        return [
            'text node' => ['<root>' . str_repeat('x', 5) . '</root>', 4],
            'attribute' => ['<root a="' . str_repeat('y', 5) . '"/>', 4],
            'cdata' => ['<root><![CDATA[' . str_repeat('z', 5) . ']]></root>', 4],
        ];
    }


    /**
     * @param non-empty-string $xml
     */
    #[DataProvider('oversizedTextProvider')]
    public function testOversizedStringDataRejectedViaProvider(string $xml, int $maxTextLen): void
    {
        $doc = DOMDocumentFactory::fromString($xml);

        $this->runTestWithElementAndConfig(
            $doc->documentElement,
            self::config(maxTextLen: $maxTextLen),
        );
    }


    #[DoesNotPerformAssertions]
    public function testSuccessfulValidationIsCachedPerDocumentAcrossProfiles(): void
    {
        $xml = '<root>' . str_repeat('a', 20) . '</root>';
        $doc = DOMDocumentFactory::fromString($xml);
        XMLLimit::flushCaches();

        XMLLimit::assertSafeXML(
            $doc->documentElement,
            self::config(maxTextLen: 32),
        );
        XMLLimit::assertSafeXML(
            $doc->documentElement,
            self::config(maxTextLen: 10),
        );
    }


    public function testCacheIsScopedToEachDocument(): void
    {
        $validDoc = DOMDocumentFactory::fromString('<root/>');
        $invalidDoc = DOMDocumentFactory::fromString('<root><child/></root>');
        $config = self::config(maxNode: 1);
        XMLLimit::flushCaches();

        XMLLimit::assertSafeXML($validDoc->documentElement, $config);

        $this->expectException(StructuralLimitException::class);
        XMLLimit::assertSafeXML($invalidDoc->documentElement, $config);
    }


    #[DoesNotPerformAssertions]
    public function testSameConfigIsCached(): void
    {
        $doc = DOMDocumentFactory::fromString('<root>ok</root>');
        $cfg = self::config(maxTextLen: 100);
        XMLLimit::flushCaches();

        XMLLimit::assertSafeXML($doc->documentElement, $cfg);
        XMLLimit::assertSafeXML($doc->documentElement, $cfg); // no throw, cache hit
    }
}
