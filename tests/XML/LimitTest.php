<?php

declare(strict_types=1);

namespace SimpleSAML\Test\XML;

use Dom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SimpleSAML\XML\Attribute;
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XML\TestUtils\ArrayizableElementTestTrait;
use SimpleSAML\XMLSchema\Type\StringValue;
use SimpleSAML\XML\Limit\XMLLimit;
use SimpleSAML\XML\Limit\XMLLimitConfig;
use SimpleSAML\XML\Exception\StructuralLimitException;

use function strval;

/**
 * Class \SimpleSAML\XML\LimitTest
 *
 * @package simplesamlphp\xml-common
 */
#[CoversClass(XMLLimit::class)]
final class LimitTest extends TestCase
{
    /** @var \Dom\XMLDocument */
    protected static Dom\Document $smallDOM;

    protected static int $maxNode = 10;
    protected static int $maxAttribute = 10;
    protected static int $maxNsDecl = 10;
    protected static int $maxDepth = 10;
    protected static int $maxNsInScope = 10;
    

    /**
     */
    public static function setUpBeforeClass(): void
    {

        self::$smallDOM = DOMDocumentFactory::fromString(
            '<root xmlns:ssp="urn:x-simplesamlphp:phpunit" xmlns:ssp2="urn:x-simplesamlphp:phpunit2" xmlns:ssp3="urn:x-simplesamlphp:phpunit3" '
          . ' ssp:test1="testvalue1">'
          . '<child1 attr1="x" attr2="y" attr3="z" attr4="a" attr5="b"/>'
           .' <child2><subchild1/></child2><child3/>'
          . ' <child4 xmlns:sspl1="urn:x-simplesamlphp:phpunit1" xmlns:sspl2="urn:x-simplesamlphp:phpunit2" '
          . ' xmlns:sspl3="urn:x-simplesamlphp:phpunit3" xmlns:sspl4="urn:x-simplesamlphp:phpunit4" '
          . '/>'
          . '</root>'
        );

    }


    /**
     */
    public function testSmallXMLGood(): void
    {
        try {
            $el = self::$smallDOM->documentElement;
            $config = new XMLLimitConfig( self::$maxNode, self::$maxAttribute,
                                          self::$maxNsDecl, self::$maxDepth, self::$maxNsInScope );
            XMLLimit::assertSafeXML( $el, $config );
            $this->assertIsObject($el);            
        }
        catch( StructuralLimitException $e ) {
        }
    }

    public function runTestWithElementAndConfig( $el, $config ): void
    {
        XMLLimit::flushCaches();
        $this->expectException(StructuralLimitException::class);
        XMLLimit::assertSafeXML( $el, $config );
    }
    
    public function testSmallXMLNodeLimit(): void
    {
        self::runTestWithElementAndConfig( self::$smallDOM->documentElement,
                                           new XMLLimitConfig( 4, self::$maxAttribute,
                                                               self::$maxNsDecl, self::$maxDepth,
                                                               self::$maxNsInScope ));
    }
    
    public function testSmallXMLAttrLimit(): void
    {
        self::runTestWithElementAndConfig( self::$smallDOM->documentElement,
                                           new XMLLimitConfig( self::$maxNode, 3,
                                                               self::$maxNsDecl, self::$maxDepth,
                                                               self::$maxNsInScope ));
    }

    public function testSmallXMLNsDeclLimit(): void
    {
        self::runTestWithElementAndConfig( self::$smallDOM->documentElement,
                                           new XMLLimitConfig( self::$maxNode, self::$maxAttribute,
                                                               2, self::$maxDepth,
                                                               self::$maxNsInScope ));
    }

    public function testSmallXMLMaxDepthLimit(): void
    {
        self::runTestWithElementAndConfig( self::$smallDOM->documentElement,
                                           new XMLLimitConfig( self::$maxNode, self::$maxAttribute,
                                                               self::$maxNsDecl, 2,
                                                               self::$maxNsInScope ));
    }

    public function testSmallXMLNsInScopeLimit(): void
    {
        self::runTestWithElementAndConfig( self::$smallDOM->documentElement,
                                           new XMLLimitConfig( self::$maxNode, self::$maxAttribute,
                                                               self::$maxNsDecl, self::$maxDepth,
                                                               3 ));
    }
    
        
        
    

}
