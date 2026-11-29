<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XML\Exception\RuntimeException;

final class DOMDocumentFactoryDoctypeTest extends TestCase
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private static function utf16be(string $s): string
    {
        return mb_convert_encoding($s, 'UTF-16BE', 'UTF-8');
    }


    private static function utf16le(string $s): string
    {
        return mb_convert_encoding($s, 'UTF-16LE', 'UTF-8');
    }

    // ------------------------------------------------------------------
    // Documents that MUST be accepted
    // ------------------------------------------------------------------

    /**
     * @return array<string, string[]>
     */
    public static function safeDocumentsProvider(): array
    {
        return [
            'utf8-simple' => [
                '<?xml version="1.0"?><root/>',
            ],
            'utf8-with-declaration' => [
                '<?xml version="1.0" encoding="UTF-8"?><root attr="value">text</root>',
            ],
            'utf8-bom' => [
                "\xEF\xBB\xBF<?xml version=\"1.0\"?><root/>",
            ],
            'utf8-long-prolog-no-doctype' => [
                '<?xml version="1.0" encoding="UTF-8"?>' .
                str_repeat('<!-- comment -->', 30) .
                '<root/>',
            ],
            'utf16le-simple' => [
                self::utf16le('<?xml version="1.0"?><root/>'),
            ],
            'utf16be-simple' => [
                self::utf16be('<?xml version="1.0"?><root/>'),
            ],
            'utf16le-bom' => [
                "\xFF\xFE" . self::utf16le('<?xml version="1.0"?><root/>'),
            ],
            'utf16be-bom' => [
                "\xFE\xFF" . self::utf16be('<?xml version="1.0"?><root/>'),
            ],
        ];
    }


    /**
     * @param non-empty-string $xml
     */
    #[DataProvider('safeDocumentsProvider')]
    public function testSafeDocumentsAreAccepted(string $xml): void
    {
        $doc = DOMDocumentFactory::fromString($xml);
        $this->assertNotNull($doc->documentElement);
    }

    // ------------------------------------------------------------------
    // Documents that MUST be rejected
    // ------------------------------------------------------------------

    /**
     * @return array<string, string[]>
     */
    public static function dangerousDocumentsProvider(): array
    {
        $doctype = '<!DOCTYPE root [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>';

        return [
            // UTF-8 variants
            'utf8-doctype' => [
                '<?xml version="1.0"?>' . $doctype . '<root/>',
            ],
            'utf8-doctype-whitespace' => [
                '<?xml version="1.0"?><!  DOCTYPE root []><root/>',
            ],
            'utf8-doctype-bom' => [
                "\xEF\xBB\xBF<?xml version=\"1.0\"?>" . $doctype . '<root/>',
            ],
            'utf8-doctype-after-comments' => [
                '<?xml version="1.0"?>' .
                str_repeat('<!-- safe comment -->', 20) .
                $doctype .
                '<root/>',
            ],

            // UTF-16LE
            'utf16le-doctype' => [
                self::utf16le('<?xml version="1.0"?>' . $doctype . '<root/>'),
            ],
            'utf16le-doctype-bom' => [
                "\xFF\xFE" . self::utf16le('<?xml version="1.0"?>' . $doctype . '<root/>'),
            ],

            // UTF-16BE
            'utf16be-doctype' => [
                self::utf16be('<?xml version="1.0"?>' . $doctype . '<root/>'),
            ],
            'utf16be-doctype-bom' => [
                "\xFE\xFF" . self::utf16be('<?xml version="1.0"?>' . $doctype . '<root/>'),
            ],
        ];
    }


    /**
     * @param non-empty-string $xml
     */
    #[DataProvider('dangerousDocumentsProvider')]
    public function testDangerousDocumentsAreRejected(string $xml): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DOCTYPE nodes are not allowed');

        DOMDocumentFactory::fromString($xml);
    }

    // ------------------------------------------------------------------
    // Edge / robustness cases
    // ------------------------------------------------------------------

    public function testPrefixLengthIsSufficient(): void
    {
        // Build a prolog that is deliberately close to the 1 KB limit
        // but still contains a DOCTYPE near the end of the prefix.
        $padding = str_repeat('<!-- x -->', 80); // ~800 bytes
        $xml = '<?xml version="1.0"?>' . $padding . '<!DOCTYPE root []><root/>';

        $this->expectException(RuntimeException::class);
        DOMDocumentFactory::fromString($xml);
    }


    public function testVeryShortDocumentWithoutDoctype(): void
    {
        $doc = DOMDocumentFactory::fromString('<root/>');
        /** @var \Dom\Element $elt */
        $elt = $doc->documentElement;
        $this->assertSame('root', $elt->localName);
    }
}
