<?php
/**
 * @file
 * Test the Scanner. This requires the InputStream tests are all good.
 */

namespace Masterminds\HTML5\Tests\Parser;

use Masterminds\HTML5\Parser\CharacterReference;

class CharacterReferenceTest extends \Masterminds\HTML5\Tests\TestCase
{
    public function testLookupName()
    {
        $this->assertEquals('&', CharacterReference::lookupName('amp'));
        $this->assertEquals('<', CharacterReference::lookupName('lt'));
        $this->assertEquals('>', CharacterReference::lookupName('gt'));
        $this->assertEquals('"', CharacterReference::lookupName('quot'));
        $this->assertEquals('∌', CharacterReference::lookupName('NotReverseElement'));

        $this->assertNull(CharacterReference::lookupName('StinkyCheese'));
    }

    public function testMaxNameLength()
    {
        $entities = new \ReflectionClass('Masterminds\HTML5\Entities');
        $statics = $entities->getStaticProperties();

        $this->assertSame(CharacterReference::MAX_NAME_LENGTH, max(array_map('strlen', array_keys($statics['byName']))));
    }

    public function testIsLegacyName()
    {
        // names the WHATWG standard defines without a trailing semicolon
        $this->assertTrue(CharacterReference::isLegacyName('amp'));
        $this->assertTrue(CharacterReference::isLegacyName('copy'));
        $this->assertTrue(CharacterReference::isLegacyName('not'));
        $this->assertTrue(CharacterReference::isLegacyName('AMP'));

        // semicolon-only names are not legacy
        $this->assertFalse(CharacterReference::isLegacyName('ecir'));
        $this->assertFalse(CharacterReference::isLegacyName('notin'));
        $this->assertFalse(CharacterReference::isLegacyName('StinkyCheese'));
    }

    public function testLookupNameDoesNotTruncateLegacyNames()
    {
        $this->assertEquals('≖', CharacterReference::lookupName('ecir'));
        $this->assertEquals('ê', CharacterReference::lookupName('ecirc'));
        $this->assertEquals('⊚', CharacterReference::lookupName('ocir'));
        $this->assertEquals('ô', CharacterReference::lookupName('ocirc'));
        $this->assertEquals('⩝', CharacterReference::lookupName('ord'));
        $this->assertEquals('º', CharacterReference::lookupName('ordm'));
        $this->assertEquals('∥', CharacterReference::lookupName('par'));
        $this->assertEquals('¶', CharacterReference::lookupName('para'));
        $this->assertEquals('⊃', CharacterReference::lookupName('sup'));
        $this->assertEquals('³', CharacterReference::lookupName('sup3'));

        $this->assertNull(CharacterReference::lookupName('Aacut'));
        $this->assertNull(CharacterReference::lookupName('am'));
    }

    public function testLookupHex()
    {
        $this->assertEquals('<', CharacterReference::lookupHex('3c'));
        $this->assertEquals('<', CharacterReference::lookupHex('003c'));
        $this->assertEquals('&', CharacterReference::lookupHex('26'));
        $this->assertEquals('}', CharacterReference::lookupHex('7d'));
        $this->assertEquals('Σ', CharacterReference::lookupHex('3A3'));
        $this->assertEquals('Σ', CharacterReference::lookupHex('03A3'));
        $this->assertEquals('Σ', CharacterReference::lookupHex('3a3'));
        $this->assertEquals('Σ', CharacterReference::lookupHex('03a3'));
    }

    public function testLookupDecimal()
    {
        $this->assertEquals('&', CharacterReference::lookupDecimal(38));
        $this->assertEquals('&', CharacterReference::lookupDecimal('38'));
        $this->assertEquals('<', CharacterReference::lookupDecimal(60));
        $this->assertEquals('Σ', CharacterReference::lookupDecimal(931));
        $this->assertEquals('Σ', CharacterReference::lookupDecimal('0931'));
    }

    public function testLookupNumericAppliesReplacementRules()
    {
        $this->assertEquals('€', CharacterReference::lookupDecimal(128));
        $this->assertEquals('€', CharacterReference::lookupHex('80'));
        $this->assertEquals('Ÿ', CharacterReference::lookupHex('9F'));
        $this->assertEquals("\u{81}", CharacterReference::lookupHex('81'));

        $this->assertEquals("\u{30000}", CharacterReference::lookupHex('30000'));
        $this->assertEquals("\u{10FFFF}", CharacterReference::lookupHex('10FFFF'));

        $this->assertEquals("\u{FFFD}", CharacterReference::lookupDecimal(0));
        $this->assertEquals("\u{FFFD}", CharacterReference::lookupHex('D800'));
        $this->assertEquals("\u{FFFD}", CharacterReference::lookupHex('110000'));
        $this->assertEquals("\u{FFFD}", CharacterReference::lookupDecimal('99999999999999999999'));
        $this->assertEquals("\u{FFFD}", CharacterReference::lookupHex('FFFFFFFFFFFFFFFFFFFF'));
    }
}
