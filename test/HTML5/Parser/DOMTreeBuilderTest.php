<?php
/**
 * @file
 * Test the Tree Builder.
 */

namespace Masterminds\HTML5\Tests\Parser;

use Masterminds\HTML5;
use Masterminds\HTML5\Parser\DOMTreeBuilder;
use Masterminds\HTML5\Parser\Scanner;
use Masterminds\HTML5\Parser\Tokenizer;

/**
 * These tests are functional, not necessarily unit tests.
 */
class DOMTreeBuilderTest extends \Masterminds\HTML5\Tests\TestCase
{
    protected $errors = array();

    /**
     * Convenience function for parsing.
     */
    protected function parse($string, array $options = array())
    {
        $treeBuilder = new DOMTreeBuilder(false, $options);
        $scanner = new Scanner($string);
        $parser = new Tokenizer($scanner, $treeBuilder);

        $parser->parse();
        $this->errors = $treeBuilder->getErrors();

        return $treeBuilder->document();
    }

    /**
     * Utility function for parsing a fragment of HTML5.
     */
    protected function parseFragment($string)
    {
        $treeBuilder = new DOMTreeBuilder(true);
        $scanner = new Scanner($string);
        $parser = new Tokenizer($scanner, $treeBuilder);

        $parser->parse();
        $this->errors = $treeBuilder->getErrors();

        return $treeBuilder->fragment();
    }

    public function testDocument()
    {
        $html = '<!DOCTYPE html><html></html>';
        $doc = $this->parse($html);

        $this->assertEquals('UTF-8', $doc->encoding);
        $this->assertInstanceOf('\DOMDocument', $doc);
        $this->assertEquals('html', $doc->documentElement->tagName);
        $this->assertEquals('http://www.w3.org/1999/xhtml', $doc->documentElement->namespaceURI);
    }

    public function testBareAmpersand()
    {
        $html = "<!doctype html>
        <html>
            <body> 
                <img src='a&b' />
                <img src='a&=' />
                <img src='a&=c' />
                <img src='a&=9' />
            </body>
        </html>";
        $doc = $this->parse($html);

        $this->assertEmpty($this->errors);
        $this->assertXmlStringEqualsXmlString('
        <!DOCTYPE html>
        <html xmlns="http://www.w3.org/1999/xhtml"><body> 
                <img src="a&amp;b"/>
                <img src="a&amp;="/>
                <img src="a&amp;=c"/>
                <img src="a&amp;=9"/>
            </body>
        </html>', $doc->saveXML());
    }

    public function testBareAmpersandNotAllowedInAttributes()
    {
        $html = "<!doctype html>
        <html>
            <body>
                <img src='a&' />
                <img src='a&+' />
            </body>
        </html>";
        $doc = $this->parse($html);

        $this->assertCount(2, $this->errors);
        $this->assertXmlStringEqualsXmlString('
        <!DOCTYPE html>
        <html xmlns="http://www.w3.org/1999/xhtml"><body> 
                <img src="a&amp;"/>
                <img src="a&amp;+"/>
            </body>
        </html>', $doc->saveXML());
    }

    public function testBareAmpersandNotAllowedInBody()
    {
        $html = '<!doctype html>
        <html>
            <body> 
                a&b
                a&=
                a&=c
                a&=9
                a&+
                a& -- valid
            </body>
        </html>';
        $doc = $this->parse($html);

        $this->assertCount(5, $this->errors);
        $this->assertXmlStringEqualsXmlString('
        <!DOCTYPE html>
        <html xmlns="http://www.w3.org/1999/xhtml"><body> 
                a&amp;b
                a&amp;=
                a&amp;=c
                a&amp;=9
                a&amp;+
                a&amp; -- valid
            </body>
        </html>', $doc->saveXML());
    }

    public function testEntityAtEndOfFile()
    {
        $fragment = $this->parseFragment('&#');
        $this->assertInstanceOf('DOMDocumentFragment', $fragment);
        $this->assertSame('&#', $fragment->textContent);
        $this->assertEquals('Line 1, Col 2: Expected &#DEC; &#HEX;, got EOF', $this->errors[0]);
    }

    public function testNumericCharacterReferenceWithoutSemicolon()
    {
        // a missing semicolon is a parse error, but the reference is
        // still consumed
        $fragment = $this->parseFragment('&#97a');
        $this->assertSame('aa', $fragment->textContent);

        $fragment = $this->parseFragment('&#x41x');
        $this->assertSame('Ax', $fragment->textContent);
    }

    public function testLegacyNamedCharacterReferenceWithoutSemicolon()
    {
        // legacy names defined without a semicolon match even without one
        $fragment = $this->parseFragment('&copy');
        $this->assertSame('©', $fragment->textContent);

        // non-legacy names require the semicolon
        $fragment = $this->parseFragment('&ecir');
        $this->assertSame('&ecir', $fragment->textContent);
    }

    public function testLongestNamedCharacterReferenceWins()
    {
        // &notin; is a longer match than the legacy &not
        $fragment = $this->parseFragment('&notin;');
        $this->assertSame('∉', $fragment->textContent);

        // without a valid longer match the legacy &not is consumed
        $fragment = $this->parseFragment('&noti;');
        $this->assertSame('¬i;', $fragment->textContent);
    }

    public function testNamedCharacterReferenceWithoutSemicolonInAttribute()
    {
        // in attribute values a semicolonless legacy match followed by an
        // alphanumeric or '=' is not consumed
        $fragment = $this->parseFragment('<a href="x&copy=1">y</a>');
        $a = $fragment->firstChild;
        $this->assertSame('x&copy=1', $a->getAttribute('href'));

        // followed by anything else the reference is consumed
        $fragment = $this->parseFragment('<a href="x&copy">y</a>');
        $a = $fragment->firstChild;
        $this->assertSame('x©', $a->getAttribute('href'));

        // the exception does not apply outside of attribute values
        $fragment = $this->parseFragment('x&copy=1');
        $this->assertSame('x©=1', $fragment->textContent);
    }

    public function testNumericCharacterReferenceWithoutDigitsStaysLiteral()
    {
        foreach (array('&#', '&#a', '&# 1', '&#-1', '&#;', '&#x', '&#xg', '&#x;') as $input) {
            $fragment = $this->parseFragment($input);
            $this->assertSame($input, $fragment->textContent);

            $fragment = $this->parseFragment('<a href="' . $input . '">y</a>');
            $this->assertSame($input, $fragment->firstChild->getAttribute('href'));
        }
    }

    public function testHexadecimalZeroCharacterReference()
    {
        foreach (array('&#x0;', '&#x0', '&#0;', '&#0') as $input) {
            $fragment = $this->parseFragment($input);
            $this->assertSame("\xEF\xBF\xBD", $fragment->textContent);
        }
    }

    public function testStrangeCapitalization()
    {
        $html = '<!doctype html>
        <html>
            <head>
                <Title>Hello, world!</TitlE>
            </head>
            <body>TheBody<script>foo</script></body>
        </html>';
        $doc = $this->parse($html);

        $this->assertInstanceOf('\DOMDocument', $doc);
        $this->assertEquals('html', $doc->documentElement->tagName);

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('x', 'http://www.w3.org/1999/xhtml');

        $this->assertEquals('Hello, world!', $xpath->query('//x:title')->item(0)->nodeValue);
        $this->assertEquals('foo', $xpath->query('//x:script')->item(0)->nodeValue);
    }

    public function testDocumentWithDisabledNamespaces()
    {
        $html = '<!DOCTYPE html><html></html>';
        $doc = $this->parse($html, array('disable_html_ns' => true));

        $this->assertInstanceOf('\DOMDocument', $doc);
        $this->assertEquals('html', $doc->documentElement->tagName);
        $this->assertNull($doc->documentElement->namespaceURI);
    }

    public function testDocumentWithATargetDocument()
    {
        $targetDom = new \DOMDocument();

        $html = '<!DOCTYPE html><html></html>';
        $doc = $this->parse($html, array('target_document' => $targetDom));

        $this->assertInstanceOf('\DOMDocument', $doc);
        $this->assertSame($doc, $targetDom);
        $this->assertEquals('html', $doc->documentElement->tagName);
    }

    public function testDocumentFakeAttrAbsence()
    {
        $html = '<!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml"><body>foo</body></html>';
        $doc = $this->parse($html, array('xmlNamespaces' => true));

        $xp = new \DOMXPath($doc);
        $this->assertEquals(0, $xp->query('//@html5-php-fake-id-attribute')->length);
    }

    public function testFragment()
    {
        $html = '<div>test</div><span>test2</span>';
        $doc = $this->parseFragment($html);

        $this->assertInstanceOf('\DOMDocumentFragment', $doc);
        $this->assertTrue($doc->hasChildNodes());
        $this->assertEquals('div', $doc->childNodes->item(0)->tagName);
        $this->assertEquals('test', $doc->childNodes->item(0)->textContent);
        $this->assertEquals('span', $doc->childNodes->item(1)->tagName);
        $this->assertEquals('test2', $doc->childNodes->item(1)->textContent);
    }

    public function testDottedCustomElementName()
    {
        $doc = $this->parseFragment('<user-card.v2>one</user-card.v2><p>two</p>');

        $this->assertSame('user-card.v2', $doc->firstChild->tagName);
        $this->assertSame('p', $doc->firstChild->nextSibling->tagName);
    }

    public function testElements()
    {
        $html = '<!DOCTYPE html><html><head><title></title></head><body></body></html>';
        $doc = $this->parse($html);
        $root = $doc->documentElement;

        $this->assertEquals('html', $root->tagName);
        $this->assertEquals('html', $root->localName);
        $this->assertEquals('html', $root->nodeName);

        $this->assertEquals(2, $root->childNodes->length);
        $kids = $root->childNodes;

        $this->assertEquals('head', $kids->item(0)->tagName);
        $this->assertEquals('body', $kids->item(1)->tagName);

        $head = $kids->item(0);
        $this->assertEquals(1, $head->childNodes->length);
        $this->assertEquals('title', $head->childNodes->item(0)->tagName);
    }

    public function testImplicitNamespaces()
    {
        $dom = $this->parse('<!DOCTYPE html><html><body><a xlink:href="bar">foo</a></body></html>');
        $a = $dom->getElementsByTagName('a')->item(0);
        $attr = $a->getAttributeNode('xlink:href');
        $this->assertEquals('http://www.w3.org/1999/xlink', $attr->namespaceURI);

        $dom = $this->parse('<!DOCTYPE html><html><body><a xml:base="bar">foo</a></body></html>');
        $a = $dom->getElementsByTagName('a')->item(0);
        $attr = $a->getAttributeNode('xml:base');
        $this->assertEquals('http://www.w3.org/XML/1998/namespace', $attr->namespaceURI);
    }

    public function testCustomImplicitNamespaces()
    {
        $dom = $this->parse('<!DOCTYPE html><html><body><a t:href="bar">foo</a></body></html>', array(
            'implicitNamespaces' => array(
                't' => 'http://www.example.com',
            ),
        ));
        $a = $dom->getElementsByTagName('a')->item(0);
        $attr = $a->getAttributeNode('t:href');
        $this->assertEquals('http://www.example.com', $attr->namespaceURI);

        $dom = $this->parse('<!DOCTYPE html><html><body><t:a>foo</t:a></body></html>', array(
            'implicitNamespaces' => array(
                't' => 'http://www.example.com',
            ),
        ));
        $list = $dom->getElementsByTagNameNS('http://www.example.com', 'a');
        $this->assertEquals(1, $list->length);
    }

    public function testXmlNamespaces()
    {
        $dom = $this->parse(
            '<!DOCTYPE html><html>
            <t:body xmlns:t="http://www.example.com">
                <a t:href="bar">foo</a>
            </body>
            <div>foo</div>
          </html>', array(
                'xmlNamespaces' => true,
            ));
        $a = $dom->getElementsByTagName('a')->item(0);
        $attr = $a->getAttributeNode('t:href');
        $this->assertEquals('http://www.example.com', $attr->namespaceURI);

        $list = $dom->getElementsByTagNameNS('http://www.example.com', 'body');
        $this->assertEquals(1, $list->length);
    }

    public function testXmlNamespaceNesting()
    {
        $dom = $this->parse(
            '<!DOCTYPE html><html>
            <body xmlns:x="http://www.prefixed.com" id="body">
                <a id="bar1" xmlns="http://www.prefixed.com/bar1">
                    <b id="bar4" xmlns="http://www.prefixed.com/bar4"><x:prefixed id="prefixed"/></b>
                </a>
                <svg id="svg"></svg>
                <c id="bar2" xmlns="http://www.prefixed.com/bar2"></c>
                <div id="div"></div>
                <d id="bar3"></d>
                <xn:d xmlns:xn="http://www.prefixed.com/xn" xmlns="http://www.prefixed.com/bar5_x" id="bar5"><x id="bar5_x"/></xn:d>
            </body>
          </html>', array(
                'xmlNamespaces' => true,
            ));

        $this->assertEmpty($this->errors);

        $div = $dom->getElementById('div');
        $this->assertEquals('http://www.w3.org/1999/xhtml', $div->namespaceURI);

        $body = $dom->getElementById('body');
        $this->assertEquals('http://www.w3.org/1999/xhtml', $body->namespaceURI);

        $bar1 = $dom->getElementById('bar1');
        $this->assertEquals('http://www.prefixed.com/bar1', $bar1->namespaceURI);

        $bar2 = $dom->getElementById('bar2');
        $this->assertEquals('http://www.prefixed.com/bar2', $bar2->namespaceURI);

        $bar3 = $dom->getElementById('bar3');
        $this->assertEquals('http://www.w3.org/1999/xhtml', $bar3->namespaceURI);

        $bar4 = $dom->getElementById('bar4');
        $this->assertEquals('http://www.prefixed.com/bar4', $bar4->namespaceURI);

        $svg = $dom->getElementById('svg');
        $this->assertEquals('http://www.w3.org/2000/svg', $svg->namespaceURI);

        $prefixed = $dom->getElementById('prefixed');
        $this->assertEquals('http://www.prefixed.com', $prefixed->namespaceURI);

        $prefixed = $dom->getElementById('bar5');
        $this->assertEquals('http://www.prefixed.com/xn', $prefixed->namespaceURI);

        $prefixed = $dom->getElementById('bar5_x');
        $this->assertEquals('http://www.prefixed.com/bar5_x', $prefixed->namespaceURI);
    }

    public function testMoveNonInlineElements()
    {
        $doc = $this->parse('<p>line1<br/><hr/>line2</p>');
        $this->assertEquals('<html xmlns="http://www.w3.org/1999/xhtml"><p>line1<br/></p><hr/>line2</html>', $doc->saveXML($doc->documentElement), 'Move non-inline elements outside of inline containers.');

        $doc = $this->parse('<p>line1<div>line2</div></p>');
        $this->assertEquals('<html xmlns="http://www.w3.org/1999/xhtml"><p>line1</p><div>line2</div></html>', $doc->saveXML($doc->documentElement), 'Move non-inline elements outside of inline containers.');
    }

    public function testAttributes()
    {
        $html = "<!DOCTYPE html>
      <html>
      <head><title></title></head>
      <body id='a' class='b c'></body>
      </html>";
        $doc = $this->parse($html);
        $root = $doc->documentElement;

        $body = $root->GetElementsByTagName('body')->item(0);
        $this->assertEquals('body', $body->tagName);
        $this->assertTrue($body->hasAttributes());
        $this->assertEquals('a', $body->getAttribute('id'));
        $this->assertEquals('b c', $body->getAttribute('class'));

        $body2 = $doc->getElementById('a');
        $this->assertEquals('body', $body2->tagName);
        $this->assertEquals('a', $body2->getAttribute('id'));
    }

    public function testSVGAttributes()
    {
        $html = "<!DOCTYPE html>
      <html><body>
      <svg width='150' viewbox='2'>
      <rect textlength='2'/>
      <animatecolor>foo</animatecolor>
      </svg>
      </body></html>";
        $doc = $this->parse($html);
        $root = $doc->documentElement;

        $svg = $root->getElementsByTagName('svg')->item(0);
        $this->assertTrue($svg->hasAttribute('viewBox'));

        $rect = $root->getElementsByTagName('rect')->item(0);
        $this->assertTrue($rect->hasAttribute('textLength'));

        $ac = $root->getElementsByTagName('animateColor');
        $this->assertEquals(1, $ac->length);
    }

    public function testMathMLAttribute()
    {
        $html = '<!doctype html>
      <html lang="en">
        <body>
          <math>
            <mi>x</mi>
            <csymbol definitionurl="http://www.example.com/mathops/multiops.html#plusminus">
              <mo>&PlusMinus;</mo>
            </csymbol>
            <mi>y</mi>
          </math>
        </body>
      </html>';

        $doc = $this->parse($html);
        $root = $doc->documentElement;

        $csymbol = $root->getElementsByTagName('csymbol')->item(0);
        $this->assertTrue($csymbol->hasAttribute('definitionURL'));
    }

    public function testMissingHtmlTag()
    {
        $html = '<!DOCTYPE html><title>test</title>';
        $doc = $this->parse($html);

        $this->assertEquals('html', $doc->documentElement->tagName);
        $this->assertEquals('title', $doc->documentElement->childNodes->item(0)->tagName);
    }

    public function testComment()
    {
        $html = '<html><!--Hello World.--></html>';

        $doc = $this->parse($html);

        $comment = $doc->documentElement->childNodes->item(0);
        $this->assertEquals(XML_COMMENT_NODE, $comment->nodeType);
        $this->assertEquals('Hello World.', $comment->data);

        $html = '<!--Hello World.--><html></html>';
        $doc = $this->parse($html);

        $comment = $doc->childNodes->item(1);
        $this->assertEquals(XML_COMMENT_NODE, $comment->nodeType);
        $this->assertEquals('Hello World.', $comment->data);

        $comment = $doc->childNodes->item(2);
        $this->assertEquals(XML_ELEMENT_NODE, $comment->nodeType);
        $this->assertEquals('html', $comment->tagName);
    }

    public function testCDATA()
    {
        $html = '<!DOCTYPE html><html><math><![CDATA[test]]></math></html>';
        $doc = $this->parse($html);

        $wrapper = $doc->getElementsByTagName('math')->item(0);
        $this->assertEquals(1, $wrapper->childNodes->length);
        $cdata = $wrapper->childNodes->item(0);
        $this->assertEquals(XML_CDATA_SECTION_NODE, $cdata->nodeType);
        $this->assertEquals('test', $cdata->data);
    }

    public function testText()
    {
        $html = '<!DOCTYPE html><html><head></head><body><math>test</math></body></html>';
        $doc = $this->parse($html);

        $wrapper = $doc->getElementsByTagName('math')->item(0);
        $this->assertEquals(1, $wrapper->childNodes->length);
        $data = $wrapper->childNodes->item(0);
        $this->assertEquals(XML_TEXT_NODE, $data->nodeType);
        $this->assertEquals('test', $data->data);
    }

    public function testTextBeforeHeadNotAllowed()
    {
        // The DomTreeBuilder has special handling for text when in before head mode.
        $html = '<!DOCTYPE html><html>Foo<head></head><body>test</body></html>';
        $doc = $this->parse($html);

        $this->assertContains('Line 0, Col 0: Unexpected body tag outside of body context.', $this->errors);
        $this->assertXmlStringEqualsXmlString('<html xmlns="http://www.w3.org/1999/xhtml"><head/><body>Footest</body></html>', $doc->saveXML());
    }

    public function testHeadInBodyTriggersParseError()
    {
        $html = '<!DOCTYPE html><html><head></head><body><head></head>test</body></html>';
        $doc = $this->parse($html);

        $this->assertContains('Line 0, Col 0: Unexpected head tag outside of head context.', $this->errors);
        $this->assertXmlStringEqualsXmlString('<html xmlns="http://www.w3.org/1999/xhtml"><head/><body>test</body></html>', $doc->saveXML());
    }

    public function testBodyInBodyTriggersParseError()
    {
        $html = '<!DOCTYPE html><html><head></head><body>test<body>ba<br/>z</body></body></html>';
        $doc = $this->parse($html);

        $this->assertContains('Line 0, Col 0: Unexpected body tag outside of body context.', $this->errors);
        $this->assertXmlStringEqualsXmlString('<html xmlns="http://www.w3.org/1999/xhtml"><head/><body>testba<br/>z</body></html>', $doc->saveXML());
    }

    /**
     * @dataProvider omittedBodyTagProvider
     */
    public function testOmittedBodyTag($html, $expected)
    {
        $doc = $this->parse($html);

        $this->assertXmlStringEqualsXmlString(
            '<html xmlns="http://www.w3.org/1999/xhtml">' . $expected . '</html>',
            $doc->saveXML($doc->documentElement)
        );
    }

    public static function omittedBodyTagProvider()
    {
        $d = '<!DOCTYPE html>';

        return array(
            'text only' => array('Aaa<br>Bbb', '<head/><body>Aaa<br/>Bbb</body>'),
            'leading space' => array('  Aaa', '<head/><body>Aaa</body>'),
            'zero' => array($d . '<html>0', '<head/><body>0</body>'),
            'text after head' => array($d . '<head></head> Foo', '<head/> <body>Foo</body>'),
            'element after head' => array($d . '<head></head><p>a</p>', '<head/><body><p>a</p></body>'),
            'head content after head' => array(
                $d . '<head></head><meta a="1"><body class="c">x',
                '<head/><meta a="1"/><body class="c">x</body>',
            ),
            'end head only' => array($d . '</head>x', '<head/><body>x</body>'),
            'body after title without head' => array(
                $d . '<title>t</title><body class="c">x',
                '<title>t</title><body class="c">x</body>',
            ),
            'head after meta' => array($d . '<meta a="1"><head></head>', '<meta a="1"/><head/>'),
            'body after implied body' => array(
                'foo<body class="c" id="i">bar<body class="d" lang="en">',
                '<head/><body class="c" id="i" lang="en">foobar</body>',
            ),
            'head after implied body' => array('x<head><title>t</title></head>', '<head/><body>x<title>t</title></body>'),
            'stray html start tag' => array(
                $d . '<head><html></head><head></head>x',
                '<head><html/></head><body>x</body>',
            ),
            'body in template' => array(
                $d . '<template><body></template><body class="c">x',
                '<template><body/></template><body class="c">x</body>',
            ),
            'body in unclosed head' => array(
                $d . '<head><title>t</title><body class="c"><p>a</p></body>',
                '<head><title>t</title></head><body class="c"><p>a</p></body>',
            ),
            'element in unclosed head' => array(
                $d . '<head><meta a="1"><p>a</p><title>t</title>',
                '<head><meta a="1"/></head><body><p>a</p><title>t</title></body>',
            ),
            'text in unclosed head' => array(
                $d . '<head> <title>t</title> Foo<br>',
                '<head> <title>t</title> </head><body>Foo<br/></body>',
            ),
            'element after svg in template in unclosed head' => array(
                $d . '<head><template><svg></svg></template><p>x</p>',
                '<head><template><svg xmlns="http://www.w3.org/2000/svg"/></template></head><body><p>x</p></body>',
            ),
            'element after body in template in unclosed head' => array(
                $d . '<head><template><body></template><p>x</p>',
                '<head><template><body/></template></head><body><p>x</p></body>',
            ),
            'text after math in template in unclosed head' => array(
                $d . '<head><template><math></math></template>text',
                '<head><template><math xmlns="http://www.w3.org/1998/Math/MathML"/></template></head><body>text</body>',
            ),
            'element after svg in template in closed head' => array(
                $d . '<head><template><svg></svg></template></head><p>x</p>',
                '<head><template><svg xmlns="http://www.w3.org/2000/svg"/></template></head><body><p>x</p></body>',
            ),
            'element after math in template after head' => array(
                $d . '<head></head><template><math></math></template><p>x</p>',
                '<head/><template><math xmlns="http://www.w3.org/1998/Math/MathML"/></template><body><p>x</p></body>',
            ),
            'head content in unclosed head' => array(
                $d . '<head><noscript><link a="1"></noscript><style>a</style><template><p>b</p></template><script>1</script>',
                '<head><noscript><link a="1"/></noscript><style>a</style><template><p>b</p></template><script>1</script></head>',
            ),
        );
    }

    public function testNoHeadOrBodyIsImpliedInFragments()
    {
        $fragment = $this->parseFragment('<body><p>a</p>');
        $this->assertSame('body', $fragment->firstChild->tagName);

        $fragment = $this->parseFragment('<html>foo');
        $this->assertSame(0, $fragment->firstChild->childNodes->length);
    }

    public function testNoBodyIsImpliedInsideAnElement()
    {
        $doc = $this->parse('<!DOCTYPE html><body><div><html>foo');

        $this->assertSame(1, $doc->getElementsByTagName('body')->length);
        $this->assertSame(0, $doc->getElementsByTagName('head')->length);
    }

    public function testParseErrors()
    {
        $html = '<!DOCTYPE html><html><math><![CDATA[test';
        $doc = $this->parse($html);

        // We're JUST testing that we can access errors. Actual testing of
        // error messages happen in the Tokenizer's tests.
        $this->assertGreaterThan(0, count($this->errors));
        $this->assertTrue(is_string($this->errors[0]));
    }

    public function testProcessingInstruction()
    {
        // Test the simple case, which is where PIs are inserted into the DOM.
        $doc = $this->parse('<!DOCTYPE html><html><?foo bar?>');
        $this->assertEquals(1, $doc->documentElement->childNodes->length);
        $pi = $doc->documentElement->firstChild;
        $this->assertInstanceOf('\DOMProcessingInstruction', $pi);
        $this->assertEquals('foo', $pi->nodeName);
        $this->assertEquals('bar', $pi->data);

        // Leading xml PIs should be ignored.
        $doc = $this->parse('<?xml version="1.0"?><!DOCTYPE html><html><head></head></html>');

        $this->assertEquals(2, $doc->childNodes->length);
        $this->assertInstanceOf('\DOMDocumentType', $doc->childNodes->item(0));
        $this->assertInstanceOf('\DOMElement', $doc->childNodes->item(1));
    }

    public function testAutocloseP()
    {
        $html = '<!DOCTYPE html><html><body><p><figure></body></html>';
        $doc = $this->parse($html);

        $p = $doc->getElementsByTagName('p')->item(0);
        $this->assertEquals(0, $p->childNodes->length);
        $this->assertEquals('figure', $p->nextSibling->tagName);
    }

    /**
     * @dataProvider provideTagsAfterDeepNesting
     */
    public function testTagsAfterDeepNestingAreNotQuadratic($html)
    {
        $start = microtime(true);
        $this->parseFragment($html);

        $this->assertLessThan(0.5, microtime(true) - $start);
    }

    public static function provideTagsAfterDeepNesting()
    {
        $b = str_repeat('<b>', 5000);

        yield 'unmatched end tags' => array($b . str_repeat('</i>', 1250));
        yield 'unmatched p end tags' => array($b . str_repeat('</p>', 1250));
        yield 'block start tags' => array($b . str_repeat('<div></div>', 450));
        yield 'p start tags' => array($b . str_repeat('<p>', 1250));
        yield 'li siblings' => array($b . str_repeat('<li></i>', 1250));
        yield 'p opened in head' => array('<html><head><p><nav>' . $b . str_repeat('</p>', 1250));
    }

    public function testAutocloseLI()
    {
        $html = '<!doctype html>
      <html lang="en">
        <body>
          <ul><li>Foo<li>Bar<li>Baz</ul>
        </body>
      </html>';

        $doc = $this->parse($html);
        $length = $doc->getElementsByTagName('ul')->item(0)->childNodes->length;
        $this->assertEquals(3, $length);
    }

    public function testMathML()
    {
        $html = '<!doctype html>
      <html lang="en">
        <body>
          <math xmlns="http://www.w3.org/1998/Math/MathML">
            <mi>x</mi>
            <csymbol definitionurl="http://www.example.com/mathops/multiops.html#plusminus">
              <mo>&PlusMinus;</mo>
            </csymbol>
            <mi>y</mi>
          </math>
        </body>
      </html>';

        $doc = $this->parse($html);
        $math = $doc->getElementsByTagName('math')->item(0);
        $this->assertEquals('math', $math->tagName);
        $this->assertEquals('math', $math->nodeName);
        $this->assertEquals('math', $math->localName);
        $this->assertEquals('http://www.w3.org/1998/Math/MathML', $math->namespaceURI);
    }

    public function testSVG()
    {
        $html = '<!doctype html>
      <html lang="en">
        <body>
          <svg width="150" height="100" viewBox="0 0 3 2" xmlns="http://www.w3.org/2000/svg">
            <rect width="1" height="2" x="2" fill="#d2232c" />
            <text font-family="Verdana" font-size="32">
              <textpath xlink:href="#Foo">
                Test Text.
              </textPath>
            </text>
          </svg>
        </body>
      </html>';

        $doc = $this->parse($html);
        $svg = $doc->getElementsByTagName('svg')->item(0);
        $this->assertEquals('svg', $svg->tagName);
        $this->assertEquals('svg', $svg->nodeName);
        $this->assertEquals('svg', $svg->localName);
        $this->assertEquals('http://www.w3.org/2000/svg', $svg->namespaceURI);

        $textPath = $doc->getElementsByTagName('textPath')->item(0);
        $this->assertEquals('textPath', $textPath->tagName);
    }

    public function testForeignNamespaceEndsWhenElementIsClosedImplicitly()
    {
        // The math element is closed by its end tag while mi is still open.
        $doc = $this->parse('<!DOCTYPE html><html><body><math><mi>x</math><p>after</p></body></html>');
        $this->assertSame(DOMTreeBuilder::NAMESPACE_HTML, $doc->getElementsByTagName('p')->item(0)->namespaceURI);

        // Each svg and math element is closed along with its p by the next p.
        $doc = $this->parse('<!DOCTYPE html><html><body>' . str_repeat('<p><svg><p><math>', 3) . '<p>end</p></body></html>');
        $this->assertSame(7, $doc->getElementsByTagName('p')->length);
        foreach ($doc->getElementsByTagName('p') as $p) {
            $this->assertSame(DOMTreeBuilder::NAMESPACE_HTML, $p->namespaceURI);
        }
    }

    public function testForeignNamespaceSurvivesUnmatchedEndTag()
    {
        $doc = $this->parse('<!DOCTYPE html><html><body><svg></g><rect/></svg></body></html>');
        $this->assertSame(DOMTreeBuilder::NAMESPACE_SVG, $doc->getElementsByTagName('rect')->item(0)->namespaceURI);
    }

    public function testXmlNamespaceOfElementThatClosesForeignElement()
    {
        // The canvas element closes the p, and the svg in it, before it opens.
        $doc = $this->parse(
            '<!DOCTYPE html><html><body><p><svg><canvas xmlns="urn:x"><span></span></canvas><b></b></body></html>',
            array('xmlNamespaces' => true)
        );
        $this->assertSame('urn:x', $doc->getElementsByTagName('span')->item(0)->namespaceURI);
        $this->assertSame(DOMTreeBuilder::NAMESPACE_HTML, $doc->getElementsByTagName('b')->item(0)->namespaceURI);
    }

    public function testXmlNamespaceOfElementClosedByTreeBuildingRules()
    {
        // The first li is closed by the second one.
        $doc = $this->parse(
            '<!DOCTYPE html><html><body><ul><li xmlns="urn:a"><li></li></ul><p>after</p></body></html>',
            array('xmlNamespaces' => true)
        );
        $this->assertSame(DOMTreeBuilder::NAMESPACE_HTML, $doc->getElementsByTagName('p')->item(0)->namespaceURI);
    }

    public function testNoScript()
    {
        $html = '<!DOCTYPE html><html><head><noscript>No JS</noscript></head></html>';
        $doc = $this->parse($html);
        $this->assertEmpty($this->errors);
        $noscript = $doc->getElementsByTagName('noscript')->item(0);
        $this->assertEquals('noscript', $noscript->tagName);

        $html = '<!DOCTYPE html><html><body><noscript><p>No JS</p></noscript></body></html>';
        $doc = $this->parse($html);
        $this->assertEmpty($this->errors);
        $p = $doc->getElementsByTagName('p')->item(0);
        $this->assertEquals('p', $p->tagName);
    }

    /**
     * Regression for issue #13.
     */
    public function testRegressionHTMLNoBody()
    {
        $html = '<!DOCTYPE html><html><span id="test">Test</span></html>';
        $doc = $this->parse($html);
        $span = $doc->getElementById('test');

        $this->assertEmpty($this->errors);

        $this->assertEquals('span', $span->tagName);
        $this->assertEquals('Test', $span->textContent);
    }

    public function testInstructionProcessor()
    {
        $string = '<!DOCTYPE html><html><?foo bar ?></html>';

        $treeBuilder = new DOMTreeBuilder();
        $is = new InstructionProcessorMock();
        $treeBuilder->setInstructionProcessor($is);

        $scanner = new Scanner($string);
        $parser = new Tokenizer($scanner, $treeBuilder);

        $parser->parse();
        $dom = $treeBuilder->document();
        $div = $dom->getElementsByTagName('div')->item(0);

        $this->assertEquals(1, $is->count);
        $this->assertEquals('foo', $is->name);
        $this->assertEquals('bar ', $is->data);
        $this->assertEquals('div', $div->tagName);
        $this->assertEquals('foo', $div->textContent);
    }

    public function testSelectGroupedOptions()
    {
        $html = <<<EOM
<!DOCTYPE html>
<html>
    <head>
        <title>testSelectGroupedOptions</title>
    </head>
    <body>
        <select>
            <optgroup id="first" label="first">
                <option value="foo">foo</option>
                <option value="bar">bar</option>
                <option value="baz">baz</option>
            </optgroup>
            <optgroup id="second" label="second">
                <option value="lorem">lorem</option>
                <option value="ipsum">ipsum</option>
            </optgroup>
         </select>
    </body>
</html>
EOM;
        $dom = $this->parse($html);

        $this->assertSame(3, $dom->getElementById('first')->getElementsByTagName('option')->length);
        $this->assertSame(2, $dom->getElementById('second')->getElementsByTagName('option')->length);
    }

    public function testVoidTag()
    {
        $html = <<<EOM
<!DOCTYPE html>
<html>
    <head>
        <title>testVoidTag</title>
        <meta>
        <meta>
    </head>
    <body></body>
</html>
EOM;

        $dom = $this->parse($html);
        $this->assertSame(2, $dom->getElementsByTagName('meta')->length);
        $this->assertSame(0, $dom->getElementsByTagName('meta')->item(0)->childNodes->length);
        $this->assertSame(0, $dom->getElementsByTagName('meta')->item(1)->childNodes->length);
    }

    public function testIgnoreSelfClosingTag()
    {
        $html = <<<EOM
<!DOCTYPE html>
<html>
    <head>
        <title>testIllegalSelfClosingTag</title>
    </head>
    <body>
        <div /><span>Hello, World!</span></div>
    </body>
</html>
EOM;

        $dom = $this->parse($html);
        $this->assertSame(1, $dom->getElementsByTagName('div')->item(0)->childNodes->length);
    }

    public function testIAudioInParagraph()
    {
        $html = <<<EOM
<!DOCTYPE html>
<html>
    <head>
        <title>testIllegalSelfClosingTag</title>
    </head>
    <body>
    <p>
        <audio preload="none" controls="controls">
            <source src="https://example.com/test.mp3" type="audio/mpeg" />
            Your browser does not support the audio element.
        </audio>
     </p>
    </body>
</html>>
</html>
EOM;

        $dom = $this->parse($html);
        $audio = $dom->getElementsByTagName('audio')->item(0);

        $this->assertSame('p', $audio->parentNode->nodeName);
        $this->assertSame(3, $audio->childNodes->length);
    }

    public function testClosingBr()
    {
        $html = <<<EOM
<!DOCTYPE html>
<html>
    <head>
        <title>testClosingBr</title>
    </head>
    <body>
    <p>
        This line ends with a normal line break <br class="attribute-should-be-retained">
        This line ends with a line break marked up as a closing tag </br class="attribute-should-be-discarded">
     </p>
    </body>
</html>>
</html>
EOM;

        $dom = $this->parse($html);

        $this->assertSame(2, $dom->getElementsByTagName('br')->length);
        $this->assertSame(1, $dom->getElementsByTagName('br')->item(0)->attributes->length);
        $this->assertSame(0, $dom->getElementsByTagName('br')->item(1)->attributes->length);
    }

    public function testXmlNamespacesWithQuoteInDeclarationDoesNotThrow()
    {
        $doc = $this->parse("<p xmlns='a\"/>'>x</p>", array('xmlNamespaces' => true));

        $p = $doc->getElementsByTagName('p')->item(0);
        $this->assertSame('a"/>', $p->namespaceURI);
        $this->assertSame('x', $p->textContent);
    }

    public function testXmlNamespacesInvalidDeclarationIgnoresErrorHandler()
    {
        set_error_handler(function ($no, $str) {
            throw new \ErrorException($str, 0, $no);
        });

        $previous = libxml_use_internal_errors(false);
        try {
            $doc = $this->parse("<p xmlns='a\x01b'>x</p>", array('xmlNamespaces' => true));
            $this->assertSame('x', $doc->textContent);
            $this->assertFalse(libxml_use_internal_errors($previous), 'libxml error mode is restored');
        } finally {
            libxml_use_internal_errors($previous);
            restore_error_handler();
        }
    }

    /**
     * @dataProvider foreignContentProvider
     */
    public function testRawTextDependsOnForeignContent($html, $expected, array $options = array())
    {
        $html5 = new HTML5($options);

        $this->assertSame($expected, $html5->saveHTML($html5->loadHTMLFragment($html)));
    }

    public static function foreignContentProvider()
    {
        $img = '<img src=x>';
        $out = '<img src="x">';
        $text = '&lt;img src=x&gt;';

        return array(
            'svg style holds markup' => array('<svg><style>' . $img . '</style></svg>', '<svg><style /></svg>' . $out),
            'math style holds elements' => array('<math><style><g></g></style></math>', '<math><style><g /></style></math>'),
            'svg script holds text' => array('<svg><script>a&lt;b</script></svg>', '<svg><script>a&lt;b</script></svg>'),
            'svg title holds no rcdata' => array(
                '<svg><title><p><!--</title>' . $img . '--></p></title></svg>',
                '<svg><title><p><!--</title>' . $img . '--></p></title></svg>',
            ),
            'style in foreignObject is raw text' => array(
                '<svg><foreignObject><style>' . $img . '</style></foreignObject></svg>',
                '<svg><foreignObject><style>' . $img . '</style></foreignObject></svg>',
            ),
            'style in annotation-xml with html is raw text' => array(
                '<math><annotation-xml encoding="TEXT/HTML"><style>' . $img . '</style></annotation-xml></math>',
                '<math><annotation-xml encoding="TEXT/HTML"><style>' . $img . '</style></annotation-xml></math>',
            ),
            'style in annotation-xml holds markup' => array(
                '<math><annotation-xml><style><g></g></style></annotation-xml></math>',
                '<math><annotation-xml><style><g /></style></annotation-xml></math>',
            ),
            'style in mi is raw text' => array(
                '<math><mi><style>' . $img . '</style></mi></math>',
                '<math><mi><style>' . $img . '</style></mi></math>',
            ),
            'style in mglyph in mi is not raw text' => array(
                '<math><mi><mglyph><style>&lt;img src=x&gt;</style></mglyph></mi></math>',
                '<math><mi><mglyph><style>' . $text . '</style></mglyph></mi></math>',
            ),
            'math in svg stays svg' => array(
                '<svg><math><mi><style>&lt;img src=x&gt;</style></mi></math></svg>',
                '<svg><math><mi><style>' . $text . '</style></mi></math></svg>',
            ),
            'still svg after a nested svg' => array(
                '<svg><svg></svg><style>&lt;img src=x&gt;</style></svg>',
                '<svg><svg /><style>' . $text . '</style></svg>',
            ),
            'html tag ends svg' => array(
                '<svg><g><p></p><style>' . $img . '</style>',
                '<svg><g /></svg><p></p><style>' . $img . '</style>',
            ),
            'font with color ends svg' => array('<svg><font color=red>a</font>', '<svg /><font color="red">a</font>'),
            'font without attributes stays in svg' => array('<svg><font></font></svg>', '<svg><font /></svg>'),
            'self closed foreign style' => array('<svg><style/>a</svg>', '<svg><style />a</svg>'),
            'without html namespaces' => array(
                '<svg><style>&lt;img src=x&gt;</style></svg>',
                '<svg><style>' . $text . '</style></svg>',
                array('disable_html_ns' => true),
            ),
        );
    }

    public function testImageIsImgOutsideForeignContent()
    {
        $doc = $this->parse('<!DOCTYPE html><html><body><image src="a"></image><svg><image/></svg></body></html>');

        $this->assertSame(1, $doc->getElementsByTagName('img')->length);
        $this->assertSame(DOMTreeBuilder::NAMESPACE_SVG, $doc->getElementsByTagName('image')->item(0)->namespaceURI);
        $this->assertSame(1, $doc->getElementsByTagName('image')->length);
    }

    public function testHtmlIntegrationPointHoldsHtmlElements()
    {
        $doc = $this->parse('<!DOCTYPE html><html><body><svg><foreignObject><div></div></foreignObject><g></g></svg></body></html>');

        $this->assertSame(DOMTreeBuilder::NAMESPACE_SVG, $doc->getElementsByTagName('foreignObject')->item(0)->namespaceURI);
        $this->assertSame(DOMTreeBuilder::NAMESPACE_HTML, $doc->getElementsByTagName('div')->item(0)->namespaceURI);
        $this->assertSame(DOMTreeBuilder::NAMESPACE_SVG, $doc->getElementsByTagName('g')->item(0)->namespaceURI);
    }

    public function testNestingDepthIsLimited()
    {
        $html = '<!DOCTYPE html><html><body>' . str_repeat('<div>', 10) . 'deep';

        $doc = $this->parse($html, array('max_nesting_depth' => 5));
        $xpath = new \DOMXPath($doc);
        $this->assertSame(10.0, $xpath->evaluate('count(//*[local-name()="div"])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//*[count(ancestor-or-self::*) > 5])'));
        $this->assertSame('deep', $doc->textContent);

        $doc = $this->parse($html, array('max_nesting_depth' => 0));
        $xpath = new \DOMXPath($doc);
        $this->assertSame(1.0, $xpath->evaluate('count(//*[count(ancestor-or-self::*) = 12])'));
    }

    /**
     * @dataProvider nestingDepthProvider
     */
    public function testThrowOnMaxNestingDepth($body, $throws)
    {
        if ($throws) {
            $this->expectException(\OverflowException::class);
        }

        // <html> and <body> are two of the four levels
        $doc = $this->parse('<!DOCTYPE html><html><body>' . $body, array(
            'max_nesting_depth' => 4,
            'throw_on_max_nesting_depth' => true,
        ));

        $this->assertInstanceOf(\DOMDocument::class, $doc);
    }

    public static function nestingDepthProvider()
    {
        return array(
            'at the limit' => array('<div><div></div></div>', false),
            'void element at the limit' => array('<div><br></div>', false),
            'sibling closing its parent' => array('<ul><li>a<li>b</ul>', false),
            'too deep' => array('<div><div><div>', true),
            'void element too deep' => array('<div><div><br>', true),
        );
    }
}
