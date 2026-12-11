<?php

declare(strict_types=1);

namespace SimpleSAML\XML\Limit;

use Dom;
use SimpleSAML\Assert\Assert;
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

    /** @var \WeakMap<\Dom\Element, true> */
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
        return self::$config ?? XMLLimitConfig::getHardDefaults();
    }


    public static function flushCaches(): void
    {
        self::$checked = new WeakMap();
    }


    public static function assertSafeXML(
        ?Dom\Element $root,
        ?XMLLimitConfig $config = null,
    ): void {
        self::$checked ??= new WeakMap();

        if ($root == null) {
            throw new StructuralLimitException(
                sprintf('XML structural limit exceeded: no element provided.'),
            );
        }

        $doc = $root->ownerDocument;
        if (isset(self::$checked[$doc])) {
            return; // already validated this document
        }

        $config ??= self::getDefault();
        self::$config = $config;

        self::$nodeCount = 0;
        self::$maxAttributeCount = 0;
        self::$maxObservedDepth = 0;
        self::$maxObservedNsInScope = 0;

        self::visitNode($root, 1, []);

        self::$checked[$doc] = true;
    }


    /**
    * @param array<string, string> $inScopeNs
     */
    protected static function visitNode(
        Dom\Node $node,
        int $depth,
        array $inScopeNs,
    ): void {
        if (++self::$nodeCount > self::$config->maxNode) {
            throw new StructuralLimitException(
                sprintf('XML structural limit exceeded: more than %d nodes', self::$config->maxNode),
            );
        }
        if ($depth > self::$config->maxDepth) {
            throw new StructuralLimitException(
                sprintf('XML structural limit exceeded: nesting depth > %d', self::$config->maxDepth),
            );
        }
        Assert::maxLength($node->textContent, self::$config->maxTextLen);
        self::$maxObservedDepth = max(self::$maxObservedDepth, $depth);

        if ($node->nodeType === XML_ELEMENT_NODE) {
            /** @var \Dom\Element $node */
            $attrCount = 0;
            $nsDeclCount = 0;
            $localNs = $inScopeNs;

            foreach ($node->attributes ?? [] as $attr) {
                $attrCount++;
                if ($attrCount > self::$config->maxAttribute) {
                    throw new StructuralLimitException(
                        sprintf('XML structural limit exceeded: element has > %d attributes', self::$config->maxAttribute),
                    );
                }
                // xmlns or xmlns:prefix
                if ($attr->namespaceURI === C::NS_XMLNS || str_starts_with($attr->name, 'xmlns')) {
                    $nsDeclCount++;
                    if ($nsDeclCount > self::$config->maxNsDecl) {
                        throw new StructuralLimitException(sprintf(
                            'XML structural limit exceeded: > %d namespace declarations on one element',
                            self::$config->maxNsDecl,
                        ));
                    }
                    $prefix = $attr->prefix === 'xmlns' ? $attr->localName : '';
                    $localNs[$prefix] = $attr->value;
                }
            }
            self::$maxAttributeCount = max(self::$maxAttributeCount, $attrCount);

            $nsInScope = count($localNs);
            if ($nsInScope > self::$config->maxNsInScope) {
                throw new StructuralLimitException(sprintf(
                    'XML structural limit exceeded: > %d namespaces in scope',
                    self::$config->maxNsInScope,
                ));
            }
            self::$maxObservedNsInScope = max(self::$maxObservedNsInScope, $nsInScope);

            foreach ($node->childNodes as $child) {
                self::visitNode($child, $depth + 1, $localNs);
            }
        }
    }
}
