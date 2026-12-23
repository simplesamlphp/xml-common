<?php

declare(strict_types=1);

namespace SimpleSAML\XML\Limit;

use Dom;
use SimpleSAML\XML\Constants as C;
use SimpleSAML\XML\Exception\StructuralLimitException;
use WeakMap;

use function count;
use function max;
use function sprintf;
use function str_starts_with;

final class XMLLimit
{
    private static ?XMLLimitConfig $config = null;

    /**
     * Documents are assumed to remain unchanged and use the same limits after validation.
     *
     * @var \WeakMap<\Dom\Document, true>|null
     */
    private static ?\WeakMap $checked = null;

    protected static int $nodeCount = 0;

    protected static int $maxAttributeCount = 0;

    protected static int $maxObservedDepth = 0;

    protected static int $maxObservedNsInScope = 0;


    public static function setDefault(?XMLLimitConfig $config): void
    {
        self::$config = $config;
    }


    public static function getDefault(): XMLLimitConfig
    {
        return self::$config ?? XMLLimitConfig::getDefaultXMLDefaults();
    }


    public static function flushCaches(): void
    {
        self::$checked = new WeakMap();
    }


    /**
     * Validate an XML document once using the selected limit profile.
     *
     * The document and its limit profile are assumed not to change after successful validation.
     */
    public static function assertSafeXML(
        ?Dom\Element $root,
        ?XMLLimitConfig $config = null,
    ): void {
        self::$checked ??= new WeakMap();

        if ($root === null) {
            throw new StructuralLimitException('XML structural limit exceeded: no element provided.');
        }

        $effective = $config ?? self::getDefault();

        // Only touch the global default when the caller did not pass a config
        if ($config === null) {
            self::$config = $effective;
        }

        $doc = $root->ownerDocument;
        if (isset(self::$checked[$doc])) {
            return;
        }

        self::$nodeCount = 0;
        self::$maxAttributeCount = 0;
        self::$maxObservedDepth = 0;
        self::$maxObservedNsInScope = 0;

        self::visitNode($root, 1, [], $effective);

        self::$checked[$doc] = true;
    }


    /**
     * @param array<string, string> $inScopeNs
     */
    protected static function visitNode(
        Dom\Node $node,
        int $depth,
        array $inScopeNs,
        XMLLimitConfig $config,
    ): void {
        if (++self::$nodeCount > $config->maxNode) {
            throw new StructuralLimitException(
                sprintf('XML structural limit exceeded: more than %d nodes', $config->maxNode),
            );
        }

        if ($depth > $config->maxDepth) {
            throw new StructuralLimitException(
                sprintf('XML structural limit exceeded: nesting depth > %d', $config->maxDepth),
            );
        }

        self::$maxObservedDepth = max(self::$maxObservedDepth, $depth);

        // Per-node text data only (not element textContent)
        if (
            $node->nodeType === \XML_TEXT_NODE
            || $node->nodeType === \XML_CDATA_SECTION_NODE
        ) {
            self::assertTextLength($node->nodeValue ?? '', $config->maxTextLen, 'text node');
            return; // no children to walk for limit purposes
        }

        if ($node->nodeType !== \XML_ELEMENT_NODE) {
            return; // comments, PIs, etc.
        }

        /** @var \Dom\Element $node */
        $attrCount = 0;
        $nsDeclCount = 0;
        $localNs = $inScopeNs;

        foreach ($node->attributes ?? [] as $attr) {
            $attrCount++;
            if ($attrCount > $config->maxAttribute) {
                throw new StructuralLimitException(sprintf(
                    'XML structural limit exceeded: element has > %d attributes',
                    $config->maxAttribute,
                ));
            }

            self::assertTextLength($attr->value, $config->maxTextLen, 'attribute value');

            if ($attr->namespaceURI === C::NS_XMLNS || str_starts_with($attr->name, 'xmlns')) {
                $nsDeclCount++;
                if ($nsDeclCount > $config->maxNsDecl) {
                    throw new StructuralLimitException(sprintf(
                        'XML structural limit exceeded: > %d namespace declarations on one element',
                        $config->maxNsDecl,
                    ));
                }
                $prefix = $attr->prefix === 'xmlns' ? $attr->localName : '';
                $localNs[$prefix] = $attr->value;
            }
        }
        self::$maxAttributeCount = max(self::$maxAttributeCount, $attrCount);

        $nsInScope = count($localNs);
        if ($nsInScope > $config->maxNsInScope) {
            throw new StructuralLimitException(sprintf(
                'XML structural limit exceeded: > %d namespaces in scope',
                $config->maxNsInScope,
            ));
        }
        self::$maxObservedNsInScope = max(self::$maxObservedNsInScope, $nsInScope);

        foreach ($node->childNodes as $child) {
            self::visitNode($child, $depth + 1, $localNs, $config);
        }
    }


    private static function assertTextLength(string $value, int $max, string $what): void
    {
        // Match whatever “length” means elsewhere in the library (bytes vs characters).
        if (strlen($value) > $max) {
            throw new StructuralLimitException(sprintf(
                'XML structural limit exceeded: %s longer than %d',
                $what,
                $max,
            ));
        }
    }
}
