<?php

declare(strict_types=1);

namespace SimpleSAML\XML;

use Dom;
use DOMException;
use SimpleSAML\XML\Assert\Assert;
use SimpleSAML\XML\Constants as C;
use SimpleSAML\XML\Exception\IOException;
use SimpleSAML\XML\Exception\RuntimeException;
use SimpleSAML\XPath\XPath;

use function file_get_contents;
use function mb_convert_encoding;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * @package simplesamlphp/xml-common
 */
final class DOMDocumentFactory
{
    /**
     * Base libxml options used when parsing XML.
     *
     * Note: We add LIBXML_NO_XXE automatically when available (libxml >= 2.13.0).
     *
     * @var non-negative-int
     */
    public const int DEFAULT_OPTIONS_BASE = \LIBXML_COMPACT | \LIBXML_NONET | \LIBXML_NSCLEAN;

    /**
     */
    public const int DOCTYPE_CHECK_PREFIX_LENGTH = 1024;


    /**
     * @return non-negative-int
     */
    public static function getDefaultOptions(): int
    {
        $options = self::DEFAULT_OPTIONS_BASE;

        // Add LIBXML_NO_XXE to the defaults when available (libxml >= 2.13.0)
        if (defined('LIBXML_NO_XXE')) {
            $options |= \LIBXML_NO_XXE;
        }

        return $options;
    }


    /**
     * Create a DOM XML document from an XML string.
     *
     * The input is validated to reject potentially dangerous constructs (e.g. DOCTYPE).
     * Parser warnings/notices are converted into {@see \DOMException}.
     *
     * @param non-empty-string $xml XML document as a string.
     * @param non-negative-int|null $options Libxml parser options. If {@see null}, default options will be used
     *                                      (including {@see \LIBXML_NO_XXE} when available).
     *
     * @return \Dom\XMLDocument
     *
     * @throws \SimpleSAML\Assert\AssertionFailedException If $xml is empty/whitespace-only or contains a DOCTYPE.
     * @throws \SimpleSAML\XML\Exception\RuntimeException  If dangerous XML is detected (DOCTYPE is not allowed).
     * @throws \DOMException                               If parsing emits warnings/notices or fails.
     */
    public static function fromString(
        string $xml,
        ?int $options = null,
    ): Dom\XMLDocument {
        Assert::notWhitespaceOnly($xml);
        self::assertNoDoctype($xml);

        $options = $options ?? self::getDefaultOptions();
        $prefix = substr($xml, 0, self::DOCTYPE_CHECK_PREFIX_LENGTH);
        $family = self::detectXmlEncodingFamily($prefix);

        if ($family !== 'utf-8' && $family !== 'ascii') {
            $converted = @mb_convert_encoding($xml, 'UTF-8', $family);
            if ($converted === false) {
                throw new RuntimeException('Unable to convert XML encoding to UTF-8');
            }
            $xml = $converted;
        }

        // Convert parser warnings/notices into DOMException to avoid PHP warnings leaking into test output
        set_error_handler(
            /**
             * @throws \DOMException
             */
            static function (int $severity, string $message): never {
                throw new DOMException($message);
            },
        );

        try {
            // Now always parse as UTF-8
            $domDocument = self::create();
            $loaded = $domDocument->createFromString($xml, $options, 'UTF-8');
        } finally {
            restore_error_handler();
        }

        foreach ($loaded->childNodes as $child) {
            Assert::false(
                $child->nodeType === \XML_DOCUMENT_TYPE_NODE,
                'Dangerous XML detected, DOCTYPE nodes are not allowed in the XML body',
                RuntimeException::class,
            );
        }

        return $loaded;
    }


    /**
     * Create a DOM XML document from an XML file.
     *
     * The file is read into a string and then parsed using {@see self::fromString()}.
     *
     * @param non-empty-string $file Path to the XML file.
     * @param non-negative-int|null $options Libxml parser options. If {@see null}, default options will be used
     *                                      (including {@see \LIBXML_NO_XXE} when available).
     *
     * @return \Dom\XMLDocument
     *
     * @throws \SimpleSAML\XML\Exception\IOException           If the file cannot be read.
     * @throws \SimpleSAML\Assert\AssertionFailedException     If the file content is empty/whitespace-only
     *                                                         or contains a DOCTYPE.
     * @throws \SimpleSAML\XML\Exception\RuntimeException      If dangerous XML is detected (DOCTYPE is not allowed).
     * @throws \DOMException                                   If parsing emits warnings/notices or fails.
     */
    public static function fromFile(
        string $file,
        ?int $options = null,
    ): Dom\XMLDocument {
        error_clear_last();
        $xml = @file_get_contents($file);
        if ($xml === false) {
            $e = error_get_last();
            $error = $e['message'] ?? "Check that the file exists and can be read.";

            throw new IOException("File '$file' was not loaded;  $error");
        }

        Assert::notWhitespaceOnly($xml, sprintf('File "%s" does not have content', $file), RuntimeException::class);

        return static::fromString($xml, $options);
    }


    /**
     * @param string $version
     * @param string $encoding
     */
    public static function create(string $version = '1.0', string $encoding = 'UTF-8'): Dom\XMLDocument
    {
        return Dom\XMLDocument::createEmpty($version, $encoding);
    }


    /**
     * Normalize namespace declarations in an XML document.
     *
     * This method collects namespace declarations required by prefixed elements and moves the corresponding
     * {@code xmlns:prefix} declarations to the document root, removing {@code xmlns} / {@code xmlns:*} attributes
     * from descendant elements.
     *
     * Note: this mutates the provided document and is not a substitute for XML canonicalization (C14N).
     *
     * @param \Dom\XMLDocument $doc The XML document to normalize.
     *
     * @return \Dom\XMLDocument The same document instance, potentially modified. If the document has no root element
     *                          or no namespace declarations to normalize, it is returned unchanged.
     */
    #[\Deprecated(message: "Not safe to use; will be removed in a new major release", since: "3.2.0")]
    public static function normalizeDocument(Dom\Document $doc): Dom\Document
    {
        $root = $doc->documentElement;
        if ($root === null) {
            return $doc;
        }

        $xpath = XPath::getXPath($doc);

        $xmlnsAttributes = [];

        // More reliable collection: look for attributes starting with xmlns on every element
        foreach ($xpath->query('//*') as $element) {
            if ($element instanceof Dom\Element) {
                foreach ($element->attributes as $attr) {
                    if (str_starts_with($attr->nodeName, 'xmlns')) {
                        $name = $attr->nodeName;
                        $value = $attr->nodeValue;
                        $xmlnsAttributes[$name] = $value;
                    }
                }
            }
        }

        // Remove from all elements
        foreach ($xpath->query('//*') as $element) {
            if ($element instanceof Dom\Element) {
                $toRemove = [];
                foreach ($element->attributes as $attr) {
                    if (str_starts_with($attr->nodeName, 'xmlns')) {
                        $toRemove[] = $attr->nodeName;
                    }
                }

                foreach ($toRemove as $name) {
                    $element->removeAttribute($name);
                }
            }
        }

        // Re-attach to root
        foreach ($xmlnsAttributes as $name => $value) {
            $root->setAttributeNS(C::NS_XMLNS, $name, $value);
        }

        $options = self::getDefaultOptions();
        return Dom\XMLDocument::createFromString($doc->saveXml($doc->documentElement), $options, $doc->characterSet);
    }


    /**
     * Resolve a namespace URI for a given prefix in the context of an element.
     *
     * The reserved prefixes {@code xml} and {@code xmlns} are mapped to their well-known namespace URIs.
     * For all other prefixes, this method inspects the in-scope namespaces of the document element.
     *
     * @param \Dom\Element $elt    An element belonging to the document whose in-scope namespaces will be consulted.
     * @param string|null $prefix  The namespace prefix to resolve. Use {@see null} to resolve the default namespace.
     *
     * @return string|null The namespace URI associated with the given prefix, or {@see null}
     *                     if the prefix is not bound.
     */
    public static function lookupNamespaceURI(Dom\Element $elt, ?string $prefix): ?string
    {
        // Reserved namespace, so we don't have to look for long
        if ($prefix === 'xml') {
            return C::NS_XML;
        } elseif ($prefix === 'xmlns') {
            return C::NS_XMLNS;
        }

        /** @var \Dom\NamespaceInfo[] $namespaces */
        $namespaces = $elt->getInScopeNamespaces();

        foreach ($namespaces as $ns) {
            if ($ns->prefix === $prefix) {
                return $ns->namespaceURI;
            }
        }

        return null;
    }


    /**
     * @throws \SimpleSAML\XML\Exception\RuntimeException
     */
    public static function assertNoDoctype(string $xml): void
    {
        // Fast path – UTF-8 / ASCII-compatible
        if (preg_match('/<\s*!\s*DOCTYPE\b/i', $xml) === 1) {
            throw new RuntimeException(
                'Dangerous XML detected, DOCTYPE nodes are not allowed in the XML body',
            );
        }

        $prefix = substr($xml, 0, self::DOCTYPE_CHECK_PREFIX_LENGTH);
        $family = self::detectXmlEncodingFamily($prefix);

        if ($family === 'utf-8' || $family === 'ascii') {
            return;
        }

        $decoded = @mb_convert_encoding($prefix, 'UTF-8', $family);
        if ($decoded === false) {
            return; // or throw if you prefer a stricter posture
        }

        if (preg_match('/<\s*!\s*DOCTYPE\b/i', $decoded) === 1) {
            throw new RuntimeException(
                'Dangerous XML detected, DOCTYPE nodes are not allowed in the XML body',
            );
        }
    }


    /**
     * Detect the encoding family from the first bytes of an XML document
     * according to the rules in the XML 1.0 specification (Appendix F  – Autodetection of Character Encodings).
     *
     * @return string One of: 'utf-8', 'utf-16be', 'utf-16le', 'ucs-4be', 'ucs-4le', 'ascii'
     */
    public static function detectXmlEncodingFamily(string $bytes): string
    {
        $len = strlen($bytes);
        if ($len < 2) {
            return 'utf-8';
        }

        // BOMs (most specific first)
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return 'utf-8';
        }

        if (str_starts_with($bytes, "\xFE\xFF")) {
            return 'utf-16be';
        }

        if (str_starts_with($bytes, "\xFF\xFE\x00\x00")) {
            return 'ucs-4le';
        }

        if (str_starts_with($bytes, "\xFF\xFE")) {
            return 'utf-16le';
        }

        if (str_starts_with($bytes, "\x00\x00\xFE\xFF")) {
            return 'ucs-4be';
        }

        // No BOM – look at the start of a possible XML declaration
        // <?xml  in different encodings
        if ($len >= 4) {
            if (str_starts_with($bytes, "\x3C\x3F\x78\x6D")) {          // <?xm  (UTF-8 / ASCII)
                return 'utf-8';
            }

            if (str_starts_with($bytes, "\x00\x3C\x00\x3F")) {          // UTF-16BE
                return 'utf-16be';
            }

            if (str_starts_with($bytes, "\x3C\x00\x3F\x00")) {          // UTF-16LE
                return 'utf-16le';
            }

            if (str_starts_with($bytes, "\x00\x00\x00\x3C")) {          // UCS-4BE
                return 'ucs-4be';
            }

            if (str_starts_with($bytes, "\x3C\x00\x00\x00")) {          // UCS-4LE
                return 'ucs-4le';
            }
        }

        // Fallback
        return 'utf-8';
    }
}
