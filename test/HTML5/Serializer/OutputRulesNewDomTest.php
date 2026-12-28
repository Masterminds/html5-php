<?php

namespace Masterminds\HTML5\Tests\Serializer;

use Dom\HTMLDocument;
use Dom\XMLDocument;
use Masterminds\HTML5\Serializer\OutputRules;
use Masterminds\HTML5\Serializer\Traverser;

/**
 * Serialization of the PHP 8.4 \Dom classes. The output rules are covered by OutputRulesTest, only the
 * places where the two DOM implementations differ are tested here.
 *
 * @requires PHP >= 8.4
 */
class OutputRulesNewDomTest extends \Masterminds\HTML5\Tests\TestCase
{
    private function load($body)
    {
        return HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>' . $body, LIBXML_NOERROR);
    }

    private function save($dom, array $options = array())
    {
        return $this->getInstance($options)->saveHTML($dom);
    }

    private function saveChildren($dom)
    {
        return $this->save($dom->body->childNodes);
    }

    public function testDocument()
    {
        $this->assertSame(
            '<!DOCTYPE html>' . PHP_EOL . '<html><head></head><body><p>foo</p></body></html>' . PHP_EOL,
            $this->save($this->load('<p>foo</p>'))
        );
    }

    public function testNodesAndLists()
    {
        $dom = $this->load('<p>a</p><p>b</p>');
        $fragment = $dom->createDocumentFragment();
        $fragment->appendChild($dom->createElement('i'));

        $this->assertSame('<p>a</p>', $this->save($dom->querySelector('p')));
        $this->assertSame('<p>a</p><p>b</p>', $this->save($dom->querySelectorAll('p')));
        $this->assertSame('<p>a</p><p>b</p>', $this->save($dom->getElementsByTagName('p')));
        $this->assertSame('<i></i>', $this->save($fragment));
    }

    public function newDomMarkup()
    {
        return array(
            'escaping' => array('<p title="&quot;<&amp;">&lt;b&gt;&amp;</p>'),
            'boolean and empty attributes' => array('<input disabled value="" data-a="">'),
            'raw text' => array('<script>a < b && c</script><style>a > b {}</style><iframe><p></iframe>'),
            'leading newline' => array("<pre>\n\nfoo</pre><textarea>\n\nbar</textarea>"),
            'foreign content' => array(
                '<svg viewBox="0 0 1 1"><style>&lt;img&gt;</style><a xlink:href="#a"></a><foreignObject><style>a>b</style></foreignObject></svg>',
                '<svg viewBox="0 0 1 1"><style>&lt;img&gt;</style><a xlink:href="#a" /><foreignObject><style>a>b</style></foreignObject></svg>',
            ),
            'mathml' => array(
                '<math><mi definitionurl="a"><mglyph></mglyph></mi><style>&lt;img&gt;</style></math>',
                '<math><mi definitionURL="a"><mglyph /></mi><style>&lt;img&gt;</style></math>',
            ),
            'noscript' => array(
                '<noscript><p title="</noscript>">&lt;/noscript&gt;</p><!--</noscript>--></noscript>',
                '<noscript><p title="&lt;/noscript>">&lt;/noscript&gt;</p><!--<\/noscript>--></noscript>',
            ),
            'template' => array('<template><tr><td title="a">x<template><b></b></template></td></tr></template>'),
            'template in noscript' => array(
                '<noscript><template><p title="</noscript>"></p></template></noscript>',
                '<noscript><template><p title="&lt;/noscript>"></p></template></noscript>',
            ),
        );
    }

    /**
     * @dataProvider newDomMarkup
     */
    public function testMarkup($html, $expected = null)
    {
        $this->assertSame(null === $expected ? $html : $expected, $this->saveChildren($this->load($html)));
    }

    public function testCdata()
    {
        $dom = $this->load('<div></div><svg></svg>');
        $xml = XMLDocument::createEmpty();
        $cdata = $dom->importNode($xml->createCDATASection('><img src=x onerror=1>'));

        $dom->querySelector('div')->appendChild($cdata);
        $this->assertSame('<div>&gt;&lt;img src=x onerror=1&gt;</div>', $this->save($dom->querySelector('div')));

        $dom->querySelector('svg')->appendChild($cdata);
        $this->assertSame('<svg><![CDATA[><img src=x onerror=1>]]></svg>', $this->save($dom->querySelector('svg')));
    }

    public function testDocumentNotEncodedInUtf8()
    {
        $html = "\xff\xfe" . mb_convert_encoding('<!--é--><p>é</p>', 'UTF-16LE', 'UTF-8');
        $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        $this->assertSame('<!DOCTYPE html>' . PHP_EOL . '<!--é--><html><head></head><body><p>é</p></body></html>' . PHP_EOL, $this->save($dom));
    }

    public function testXmlDocument()
    {
        $dom = XMLDocument::createFromString('<template xmlns="http://www.w3.org/1999/xhtml"><br/></template>');

        $this->assertSame('<template xmlns="http://www.w3.org/1999/xhtml"><br></template>', $this->save($dom->documentElement));
    }

    public function testRulesAcrossDocuments()
    {
        $stream = fopen('php://temp', 'w');
        $options = $this->getInstance()->getOptions();
        $rules = new OutputRules($stream, $options);
        $legacy = $this->getInstance()->loadHTMLFragment('<i data-a=""></i>');

        foreach (array($this->load('<b data-a=""></b>')->body->firstChild, $legacy->firstChild) as $node) {
            $traverser = new Traverser($node, $stream, $rules, $options);
            $traverser->walk();
        }

        $this->assertSame('<b data-a=""></b><i data-a=""></i>', stream_get_contents($stream, -1, 0));
    }

    public function testNonBooleanAttributeOverride()
    {
        $stream = fopen('php://temp', 'w');
        $rules = new class($stream) extends OutputRules {
            protected function nonBooleanAttribute(\DOMAttr $attr)
            {
                return true;
            }
        };
        $node = $this->getInstance()->loadHTMLFragment('<input disabled>')->firstChild;
        $traverser = new Traverser($node, $stream, $rules);
        $traverser->walk();

        $this->assertSame('<input disabled="">', stream_get_contents($stream, -1, 0));
    }
}
