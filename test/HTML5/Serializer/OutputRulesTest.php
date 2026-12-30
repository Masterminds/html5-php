<?php

namespace Masterminds\HTML5\Tests\Serializer;

use Masterminds\HTML5;
use Masterminds\HTML5\Serializer\OutputRules;
use Masterminds\HTML5\Serializer\Traverser;

class OutputRulesTest extends \Masterminds\HTML5\Tests\TestCase
{
    protected $markup = '<!doctype html>
    <html lang="en">
      <head>
        <meta charset="utf-8">
        <title>Test</title>
      </head>
      <body>
        <p>This is a test.</p>
      </body>
    </html>';

    /**
     * @var HTML5
     */
    protected $html5;

    /**
     * @before
     */
    public function before()
    {
        $this->html5 = $this->getInstance();
    }

    /**
     * Using reflection we make a protected method accessible for testing.
     *
     * @param string $name
     *                     The name of the method on the Traverser class to test
     *
     * @return \ReflectionMethod for the specified method
     */
    public function getProtectedMethod($name)
    {
        $class = new \ReflectionClass('\Masterminds\HTML5\Serializer\OutputRules');
        $method = $class->getMethod($name);
        if (\PHP_VERSION_ID < 80500) {
            $method->setAccessible(true);
        }

        return $method;
    }

    public function getTraverserProtectedProperty($name)
    {
        $class = new \ReflectionClass('\Masterminds\HTML5\Serializer\Traverser');
        $property = $class->getProperty($name);
        $property->setAccessible(true);

        return $property;
    }

    public function getOutputRules($options = array())
    {
        $options = $options + $this->html5->getOptions();
        $stream = fopen('php://temp', 'w');
        $dom = $this->html5->loadHTML($this->markup);
        $r = new OutputRules($stream, $options);
        $t = new Traverser($dom, $stream, $r, $options);

        return array(
            $r,
            $stream,
        );
    }

    public function testDocument()
    {
        $dom = $this->html5->loadHTML('<!doctype html><html lang="en"><body>foo</body></html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $r->document($dom);
        $expected = '<!DOCTYPE html>' . PHP_EOL . '<html lang="en"><body>foo</body></html>' . PHP_EOL;
        $this->assertEquals($expected, stream_get_contents($stream, -1, 0));
    }

    public function testEmptyDocument()
    {
        $dom = $this->html5->loadHTML('');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $r->document($dom);
        $expected = '<!DOCTYPE html>' . PHP_EOL;
        $this->assertEquals($expected, stream_get_contents($stream, -1, 0));
    }

    public function testDoctype()
    {
        $dom = $this->html5->loadHTML('<!doctype html><html lang="en"><body>foo</body></html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $m = $this->getProtectedMethod('doctype');
        $m->invoke($r, 'foo');
        $this->assertEquals('<!DOCTYPE html>' . PHP_EOL, stream_get_contents($stream, -1, 0));
    }

    public function testElement()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
    <html lang="en">
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
        <svg width="150" height="100" viewBox="0 0 3 2">
          <rect width="1" height="2" x="0" fill="#008d46" />
          <rect width="1" height="2" x="1" fill="#ffffff" />
          <rect width="1" height="2" x="2" fill="#d2232c" />
        </svg>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('div');
        $r->element($list->item(0));
        $this->assertEquals('<div id="foo" class="bar baz">foo bar baz</div>', stream_get_contents($stream, -1, 0));
    }

    public function testSerializeWithNamespaces()
    {
        $this->html5 = $this->getInstance(array(
            'xmlNamespaces' => true,
        ));

        $source = '
            <!DOCTYPE html>
            <html><body id="body" xmlns:x="http://www.prefixed.com">
                    <a id="bar1" xmlns="http://www.prefixed.com/bar1">
                        <b id="bar4" xmlns="http://www.prefixed.com/bar4"><x:prefixed id="prefixed">xy</x:prefixed></b>
                    </a>
                    <svg id="svg">svg</svg>
                    <c id="bar2" xmlns="http://www.prefixed.com/bar2"></c>
                    <div id="div"></div>
                    <d id="bar3"></d>
                    <xn:d id="bar5" xmlns:xn="http://www.prefixed.com/xn" xmlns="http://www.prefixed.com/bar5_x"><x id="bar5_x">y</x></xn:d>
                </body>
            </html>';

        $dom = $this->html5->loadHTML($source, array(
            'xmlNamespaces' => true,
        ));
        $this->assertFalse($this->html5->hasErrors(), print_r($this->html5->getErrors(), 1));

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $t->walk();
        $rendered = stream_get_contents($stream, -1, 0);

        $clear = function ($s) {
            return trim(preg_replace('/[\s]+/', ' ', $s));
        };

        $this->assertEquals($clear($source), $clear($rendered));
    }

    public function testElementWithScript()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
    <html lang="en">
      <head>
        <script>
          var $jQ = jQuery.noConflict();
          // Use jQuery via $jQ(...)
          $jQ(document).ready(function () {
            $jQ("#mktFrmSubmit").wrap("<div class=\'buttonSubmit\'></div>");
            $jQ(".buttonSubmit").prepend("<span></span>");
          });
        </script>
      </head>
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $script = $dom->getElementsByTagName('script');
        $r->element($script->item(0));
        $this->assertEquals(
            '<script>
          var $jQ = jQuery.noConflict();
          // Use jQuery via $jQ(...)
          $jQ(document).ready(function () {
            $jQ("#mktFrmSubmit").wrap("<div class=\'buttonSubmit\'></div>");
            $jQ(".buttonSubmit").prepend("<span></span>");
          });
        </script>', stream_get_contents($stream, -1, 0));
    }

    public function testElementWithStyle()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
    <html lang="en">
      <head>
        <style>
          body > .bar {
            display: none;
          }
        </style>
      </head>
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $style = $dom->getElementsByTagName('style');
        $r->element($style->item(0));
        $this->assertEquals('<style>
          body > .bar {
            display: none;
          }
        </style>', stream_get_contents($stream, -1, 0));
    }

    public function testOpenTag()
    {
        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('div');
        $m = $this->getProtectedMethod('openTag');
        $m->invoke($r, $list->item(0));
        $this->assertEquals('<div id="foo" class="bar baz">', stream_get_contents($stream, -1, 0));
    }

    public function testCData()
    {
        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body>
        <div><![CDATA[bar]]></div>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('div');
        $r->cdata($list->item(0)->childNodes->item(0));
        $this->assertEquals('<![CDATA[bar]]>', stream_get_contents($stream, -1, 0));

        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body>
        <div id="foo"></div>
      </body>
    </html>');

        $dom->getElementById('foo')->appendChild($dom->createElementNS('http://www.w3.org/2000/svg', 'svg'))
            ->appendChild(new \DOMCdataSection(']]>Foo<[![CDATA test ]]>'));

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());
        $list = $dom->getElementsByTagName('svg');
        $r->cdata($list->item(0)->childNodes->item(0));

        $this->assertEquals('<![CDATA[]]]]><![CDATA[>Foo<[![CDATA test ]]]]><![CDATA[>]]>', stream_get_contents($stream, -1, 0));
    }

    /**
     * @dataProvider cdataProvider
     */
    public function testCDataWhichBrowsersWouldReadAsMarkup($html, $expected)
    {
        $this->assertSame($expected, $this->html5->saveHTML($this->html5->loadHTMLFragment($html)));
    }

    public static function cdataProvider()
    {
        $cdata = '<![CDATA[><img src=x>]]>';
        $text = '&gt;&lt;img src=x&gt;';

        return array(
            'in an HTML element' => array('<div>' . $cdata . '</div>', '<div>' . $text . '</div>'),
            'at the top of a fragment' => array($cdata, $text),
            'in an integration point' => array(
                '<svg><foreignObject>' . $cdata . '</foreignObject></svg>',
                '<svg><foreignObject>' . $text . '</foreignObject></svg>',
            ),
            'in svg' => array('<svg>' . $cdata . '</svg>', '<svg>' . $cdata . '</svg>'),
            'without a ">"' => array('<div><![CDATA[a <b]]></div>', '<div><![CDATA[a <b]]></div>'),
        );
    }

    public function testComment()
    {
        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body>
        <div><!-- foo --></div>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('div');
        $r->comment($list->item(0)->childNodes->item(0));
        $this->assertEquals('<!-- foo -->', stream_get_contents($stream, -1, 0));

        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body>
        <div id="foo"></div>
      </body>
      </html>');
        $dom->getElementById('foo')->appendChild(new \DOMComment('<!-- --> --> Foo -->'));

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('div');
        $r->comment($list->item(0)->childNodes->item(0));

        // The data must not end the comment.
        $this->assertEquals('<!--<!-- --&gt; --&gt; Foo --&gt;-->', stream_get_contents($stream, -1, 0));
    }

    /**
     * @dataProvider commentBreakoutProvider
     */
    public function testCommentCannotBeClosedByItsData($data, $expected)
    {
        $dom = $this->html5->loadHTML('<!DOCTYPE html><html><body></body></html>');
        $body = $dom->getElementsByTagName('body')->item(0);
        $body->appendChild($dom->createComment($data));

        $contents = $this->html5->saveHTML($body);
        $this->assertSame('<body><!--' . $expected . '--></body>', $contents);

        $reparsed = $this->html5->loadHTML('<!DOCTYPE html><html>' . $contents . '</html>');
        $body = $reparsed->getElementsByTagName('body')->item(0);
        $this->assertSame(1, $body->childNodes->length);
        $this->assertSame($expected, $body->firstChild->data);
    }

    public static function commentBreakoutProvider()
    {
        return array(
            'closer' => array('--><script>alert(1)</script>', '--&gt;<script>alert(1)</script>'),
            'bang closer' => array('a--!><img>', 'a--!&gt;<img>'),
            'leading ">"' => array('><img>', '&gt;<img>'),
            'leading "->"' => array('-><img>', '-&gt;<img>'),
            'repeated closers' => array('>-->--->--!>', '&gt;--&gt;---&gt;--!&gt;'),
        );
    }

    /**
     * @dataProvider safeCommentProvider
     */
    public function testSafeCommentIsNotChanged($data)
    {
        $dom = $this->html5->loadHTML('<!DOCTYPE html><html><body></body></html>');
        $body = $dom->getElementsByTagName('body')->item(0);
        $body->appendChild($dom->createComment($data));

        $this->assertSame('<body><!--' . $data . '--></body>', $this->html5->saveHTML($body));
    }

    public static function safeCommentProvider()
    {
        $data = array('', ' a > b -> c ', '<!-- nested', '<!--', '<!-', '-', '--', '--!', 'a-', 'a--', 'a--!', '!>', '-!>', ' >', '-- >', '--!->', '--?>', '&gt;', "\xc3\xa9");

        return array_combine($data, array_map(function ($d) {
            return array($d);
        }, $data));
    }

    public function testText()
    {
        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <head>
        <script>baz();</script>
      </head>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('script');
        $r->text($list->item(0)->childNodes->item(0));
        $this->assertEquals('baz();', stream_get_contents($stream, -1, 0));

        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <head id="foo"></head>
    </html>');
        $foo = $dom->getElementById('foo');
        $foo->appendChild(new \DOMText('<script>alert("hi");</script>'));

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $r->text($foo->firstChild);
        $this->assertEquals('&lt;script&gt;alert("hi");&lt;/script&gt;', stream_get_contents($stream, -1, 0));
    }

    public function testEntityReference()
    {
        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body></body>
    </html>');

        $body = $dom->getElementsByTagName('body')->item(0);
        $span = $dom->createElement('span', 'Identit&eacute;');
        $body->appendChild($span);

        // The entity reference carries the name only: nodeValue is null and
        // textContent is empty, so it cannot go through text().
        $reference = $span->lastChild;
        $this->assertEquals(XML_ENTITY_REF_NODE, $reference->nodeType);

        // The traverser has to dispatch it, otherwise the node is skipped silently
        // and the reference disappears from the output.
        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $t->node($span);
        $this->assertEquals('<span>Identit&eacute;</span>', stream_get_contents($stream, -1, 0));

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $r->entityReference($reference);
        $this->assertEquals('&eacute;', stream_get_contents($stream, -1, 0));
    }

    public function testNl()
    {
        list($o, $s) = $this->getOutputRules();

        $m = $this->getProtectedMethod('nl');
        $m->invoke($o);
        $this->assertEquals(PHP_EOL, stream_get_contents($s, -1, 0));
    }

    public function testWr()
    {
        list($o, $s) = $this->getOutputRules();

        $m = $this->getProtectedMethod('wr');
        $m->invoke($o, 'foo');
        $this->assertEquals('foo', stream_get_contents($s, -1, 0));
    }

    public function testWrWithNullNodeValue()
    {
        // Namespace nodes with an empty URI (xmlns:w="") can expose a null nodeValue; verify no error on serialization.
        $this->html5 = $this->getInstance(array('xmlNamespaces' => true));
        $input = '<!doctype html><html><body><span xmlns:w="" data-x="1"></span></body></html>';
        $dom = $this->html5->loadHTML($input);
        $result = $this->html5->saveHTML($dom);
        $this->assertTrue(false !== strpos($result, 'xmlns:w=""'));
    }

    public function getEncData()
    {
        return array(
            array(
                false,
                '&\'<>"',
                '&amp;\'&lt;&gt;"',
                '&amp;&apos;&lt;&gt;&quot;',
            ),
            array(
                false,
                'This + is. a < test',
                'This + is. a &lt; test',
                'This &plus; is&period; a &lt; test',
            ),
            array(
                false,
                '.+#',
                '.+#',
                '&period;&plus;&num;',
            ),

            array(
                false,
                '&lt; &amp;amp; &#60; &copy',
                '&amp;lt; &amp;amp;amp; &amp;#60; &amp;copy',
                '&amp;lt&semi; &amp;amp&semi;amp&semi; &amp;&num;60&semi; &amp;copy',
            ),

            array(
                true,
                '.+#\'',
                '.+#\'',
                '&period;&plus;&num;&apos;',
            ),
            array(
                true,
                '?a=1&lt;=2',
                '?a=1&amp;lt;=2',
                '&quest;a&equals;1&amp;lt&semi;&equals;2',
            ),
            array(
                true,
                '&".<',
                '&amp;&quot;.<',
                '&amp;&quot;&period;&lt;',
            ),
            array(
                true,
                '&\'<>"',
                '&amp;\'<>&quot;',
                '&amp;&apos;&lt;&gt;&quot;',
            ),
            array(
                true,
                "\xc2\xa0\"'",
                '&nbsp;&quot;\'',
                '&nbsp;&quot;&apos;',
            ),
        );
    }

    /**
     * Test basic encoding of text.
     *
     * @dataProvider getEncData
     */
    public function testEnc($isAttribute, $test, $expected, $expectedEncoded)
    {
        list($o, $s) = $this->getOutputRules();
        $m = $this->getProtectedMethod('enc');

        $this->assertEquals($expected, $m->invoke($o, $test, $isAttribute));

        list($o, $s) = $this->getOutputRules(array(
            'encode_entities' => true,
        ));
        $m = $this->getProtectedMethod('enc');
        $this->assertEquals($expectedEncoded, $m->invoke($o, $test, $isAttribute));
    }

    /**
     * Test basic encoding of text.
     *
     * @dataProvider getEncData
     */
    public function testEscape($isAttribute, $test, $expected, $expectedEncoded)
    {
        list($o, $s) = $this->getOutputRules();
        $m = $this->getProtectedMethod('escape');

        $this->assertEquals($expected, $m->invoke($o, $test, $isAttribute));
    }

    public function booleanAttributes()
    {
        return array(
            array('<img alt="" ismap>'),
            array('<img alt="">'),
            array('<input type="radio" readonly>'),
            array('<input type="radio" checked disabled>'),
            array('<input type="checkbox" checked disabled>'),
            array('<input type="radio" value="" checked disabled>'),
            array('<div data-value=""></div>'),
            array('<select disabled></select>'),
            array('<div ng-app></div>'),
            array('<script defer></script>'),
        );
    }

    /**
     * @dataProvider booleanAttributes
     */
    public function testBooleanAttrs($html)
    {
        $dom = $this->html5->loadHTML('<!doctype html><html lang="en"><body>' . $html . '</body></html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $node = $dom->getElementsByTagName('body')->item(0)->firstChild;

        $m = $this->getProtectedMethod('attrs');
        $m->invoke($r, $node);

        $content = stream_get_contents($stream, -1, 0);

        $html = preg_replace('~<[a-z]+(.*)></[a-z]+>~', '\1', $html);
        $html = preg_replace('~<[a-z]+(.*)/?>~', '\1', $html);

        $this->assertEquals($content, $html);
    }

    public function testAttrs()
    {
        $dom = $this->html5->loadHTML('<!doctype html>
    <html lang="en">
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('div');

        $m = $this->getProtectedMethod('attrs');
        $m->invoke($r, $list->item(0));

        $content = stream_get_contents($stream, -1, 0);
        $this->assertEquals(' id="foo" class="bar baz"', $content);
    }

    public function testSvg()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
    <html lang="en">
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
        <svg width="150" height="100" viewBox="0 0 3 2">
          <rect width="1" height="2" x="0" fill="#008d46" />
          <rect width="1" height="2" x="1" fill="#ffffff" />
          <rect width="1" height="2" x="2" fill="#d2232c" />
          <rect id="Bar" x="300" y="100" width="300" height="100" fill="rgb(255,255,0)">
            <animate attributeName="x" attributeType="XML" begin="0s" dur="9s" fill="freeze" from="300" to="0" />
          </rect>
        </svg>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('svg');
        $r->element($list->item(0));
        $contents = stream_get_contents($stream, -1, 0);
        $this->assertMatchesRegularExpression('|<svg width="150" height="100" viewBox="0 0 3 2">|', $contents);
        $this->assertMatchesRegularExpression('|<rect width="1" height="2" x="0" fill="#008d46" />|', $contents);
        $this->assertMatchesRegularExpression('|<rect id="Bar" x="300" y="100" width="300" height="100" fill="rgb\(255,255,0\)">|', $contents);
    }

    public function testMath()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
    <html lang="en">
      <body>
        <div id="foo" class="bar baz">foo bar baz</div>
        <math>
          <mi>x</mi>
          <csymbol definitionURL="http://www.example.com/mathops/multiops.html#plusminus">
            <mo>&PlusMinus;</mo>
          </csymbol>
          <mi>y</mi>
        </math>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('math');
        $r->element($list->item(0));
        $content = stream_get_contents($stream, -1, 0);
        $this->assertMatchesRegularExpression('|<math>|', $content);
        $this->assertMatchesRegularExpression('|<csymbol definitionURL="http://www.example.com/mathops/multiops.html#plusminus">|', $content);
    }

    /**
     * @dataProvider provideEmptyAttributes
     */
    public function testEmptyAttributesWithDisabledHtmlNamespace($html, $expected)
    {
        foreach (array(false, true) as $disabled) {
            $html5 = new HTML5(array('disable_html_ns' => $disabled));

            $this->assertSame($expected, $html5->saveHTML($html5->loadHTMLFragment($html)));
        }
    }

    public static function provideEmptyAttributes()
    {
        return array(
            'listed attributes' => array(
                '<option value="" class="" selected="">a</option>',
                '<option value="" class="" selected>a</option>',
            ),
            'data attribute' => array('<p data-a="" hidden=""></p>', '<p data-a="" hidden></p>'),
            'svg' => array(
                '<svg class=""><g id="" data-a=""><a xlink:href=""></a></g></svg>',
                '<svg class><g id data-a><a xlink:href xmlns:xlink="http://www.w3.org/1999/xlink" /></g></svg>',
            ),
            'mathml' => array('<math class=""><mi id="">x</mi></math>', '<math class><mi id>x</mi></math>'),
            'html inside svg' => array(
                '<svg><foreignObject id=""><p id=""></p></foreignObject><g id=""></g></svg>',
                '<svg><foreignObject id><p id=""></p></foreignObject><g id /></svg>',
            ),
            'html inside mathml' => array('<math><mi id=""><b id=""></b></mi></math>', '<math><mi id><b id=""></b></mi></math>'),
        );
    }

    public function testNamespacedRuleWithoutNamespaces()
    {
        $html5 = new HTML5(array('disable_html_ns' => true));
        $dom = $html5->loadHTMLFragment('<p foo=""></p><svg foo=""></svg><math foo=""></math>');

        $stream = fopen('php://temp', 'w+');
        $rules = new OutputRules($stream, $html5->getOptions());
        $rules->addRule(array('nodeNamespace' => OutputRules::NAMESPACE_SVG, 'attrName' => 'foo'));
        $traverser = new Traverser($dom, $stream, $rules, $html5->getOptions());
        $traverser->walk();

        $this->assertSame('<p foo></p><svg foo="" /><math foo />', stream_get_contents($stream, -1, 0));
    }

    public function testProcessorInstruction()
    {
        $dom = $this->html5->loadHTMLFragment('<?foo bar ?>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $r->processorInstruction($dom->firstChild);
        $content = stream_get_contents($stream, -1, 0);
        $this->assertMatchesRegularExpression('|<\?foo bar \?>|', $content);
    }

    public function testAddressTag()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
    <html lang="en">
      <body>
        <address>
            <a href="../People/Raggett/">Dave Raggett</a>,
            <a href="../People/Arnaud/">Arnaud Le Hors</a>,
            contact persons for the <a href="Activity">W3C HTML Activity</a>
        </address>
      </body>
    </html>');

        $stream = fopen('php://temp', 'w');
        $r = new OutputRules($stream, $this->html5->getOptions());
        $t = new Traverser($dom, $stream, $r, $this->html5->getOptions());

        $list = $dom->getElementsByTagName('address');
        $r->element($list->item(0));
        $contents = stream_get_contents($stream, -1, 0);

        $this->assertMatchesRegularExpression('|<address>|', $contents);
        $this->assertMatchesRegularExpression('|<a href="../People/Raggett/">Dave Raggett</a>,|', $contents);
        $this->assertMatchesRegularExpression('|<a href="../People/Arnaud/">Arnaud Le Hors</a>,|', $contents);
        $this->assertMatchesRegularExpression('|contact persons for the <a href="Activity">W3C HTML Activity</a>|', $contents);
        $this->assertMatchesRegularExpression('|</address>|', $contents);
    }

    /**
     * Ensure direct DOM manipulation doesn't break TEXT_RAW elements (iframe, script, etc...).
     */
    public function testHandlingInvalidRawContent()
    {
        $dom = $this->html5->loadHTML(
    '<!doctype html>
<html lang="en" id="base">
    <body>
       <script id="template" type="x-tmpl-mustache">
           <h1>Hello!</h1>
       </script>
    </body>
</html>');

        $badNode = $dom->createElement('p', 'Bar');

        // modify the content of the TEXT_RAW element: <script id="template"> appending dom nodes
        $styleElement = $dom->getElementById('template');
        $styleElement->appendChild($badNode);

        $contents = $this->html5->saveHTML($dom);

        $this->assertTrue(false !== strpos($contents, '<script id="template" type="x-tmpl-mustache">
           <h1>Hello!</h1>
       <p>Bar</p></script>'));
    }

    public function testSvgAndMathElementsWithoutChildNodesAreHandledAsVoidTags()
    {
        $dom = $this->html5->loadHTML(
            '<!doctype html>
<html lang="en" id="base">
    <body>
       <svg></svg>
       <math></math>
    </body>
</html>');

        $contents = $this->html5->saveHTML($dom);

        self::assertMatchesRegularExpression('|^\h*<svg />$|m', $contents);
        self::assertMatchesRegularExpression('|^\h*<math />$|m', $contents);
    }

    public function testNamespaceDeclarationValueIsEscaped()
    {
        $dom = $this->html5->loadHTML("<p xmlns:x='a\"><img src=x onerror=alert(1)>'>x</p>");

        $contents = $this->html5->saveHTML($dom->documentElement);

        $this->assertStringContainsString('xmlns:x="a&quot;><img src=x onerror=alert(1)>">', $contents);
    }

    /**
     * A browser with scripting enabled reads the content of noscript as raw text.
     *
     * @dataProvider noscriptBreakoutProvider
     */
    public function testNoscriptCannotBeClosedByItsContent($html, $expected)
    {
        $dom = $this->html5->loadHTMLFragment($html);

        $this->assertSame($expected, $this->html5->saveHTML($dom));
    }

    public static function noscriptBreakoutProvider()
    {
        return array(
            'attribute' => array('<noscript><a title="</noscript><img>">l</a></noscript>', '<noscript><a title="&lt;/noscript>&lt;img>">l</a></noscript>'),
            'attribute of noscript itself' => array('<noscript title="</noscript>"></noscript>', '<noscript title="&lt;/noscript>"></noscript>'),
            'namespace declaration' => array('<noscript><p xmlns:x="</noscript>">t</p></noscript>', '<noscript><p xmlns:x="&lt;/noscript>">t</p></noscript>'),
            'comment' => array('<noscript><!--</NoScript ><img>--></noscript>', '<noscript><!--<\/NoScript ><img>--></noscript>'),
            'raw text' => array('<noscript><style></noscript><img></style></noscript>', '<noscript><style><\/noscript><img></style></noscript>'),
            'cdata' => array('<noscript><svg><![CDATA[</noscript><img>]]></svg></noscript>', '<noscript><svg><![CDATA[<\/noscript><img>]]></svg></noscript>'),
            'after a nested noscript' => array('<noscript><noscript></noscript><a title="</noscript>">l</a></noscript>', '<noscript><noscript></noscript><a title="&lt;/noscript>">l</a></noscript>'),
            'outside noscript' => array('<noscript></noscript><a title="</noscript>"><!--</noscript>--></a>', '<noscript></noscript><a title="</noscript>"><!--</noscript>--></a>'),
        );
    }

    public function testNoscriptProcessingInstructionCannotCloseNoscript()
    {
        $dom = $this->html5->loadHTML('<!DOCTYPE html><html><body><noscript></noscript></body></html>');
        $noscript = $dom->getElementsByTagName('noscript')->item(0);
        $noscript->appendChild($dom->createProcessingInstruction('x', '</noscript><img>'));

        $this->assertStringContainsString('<noscript><?x <\/noscript&gt;<img&gt;?></noscript>', $this->html5->saveHTML($dom));
        $this->assertStringContainsString('<noscript><?x <\/noscript><img>?></noscript>', $this->html5->saveHTML($dom, array('raw_processing_instructions' => true)));
    }

    /**
     * Raw text ends at the first end tag with the element's name, so data
     * set through the DOM must not be written out with one in it.
     *
     * @dataProvider rawTextElementProvider
     */
    public function testRawTextCannotBeClosedByItsData($name)
    {
        $dom = $this->html5->loadHTML('<!DOCTYPE html><html><body></body></html>');
        $body = $dom->getElementsByTagName('body')->item(0);
        $element = $body->appendChild($dom->createElement($name));
        $element->appendChild($dom->createTextNode('a</' . strtoupper($name) . '><img src=x>b'));

        $contents = $this->html5->saveHTML($body);
        $this->assertSame(
            '<body><' . $name . '>a<\\/' . strtoupper($name) . '><img src=x>b</' . $name . '></body>',
            $contents
        );

        $this->assertSame(
            'a<\\/' . strtoupper($name) . '><img src=x>b',
            $this->html5->saveHTML($element->firstChild)
        );

        $reparsed = $this->html5->loadHTML('<!DOCTYPE html><html>' . $contents . '</html>');
        $this->assertSame(0, $reparsed->getElementsByTagName('img')->length);
    }

    public static function rawTextElementProvider()
    {
        return array(
            array('script'), array('style'), array('xmp'),
            array('iframe'), array('noembed'), array('noframes'),
        );
    }

    /**
     * Browsers read a processing instruction as a comment which ends at the first ">".
     *
     * @dataProvider processingInstructionProvider
     */
    public function testProcessingInstructionEndsWhereBrowsersEndIt($html, $expected)
    {
        $dom = $this->html5->loadHTMLFragment($html);

        $this->assertSame($expected, $this->html5->saveHTML($dom));
    }

    public static function processingInstructionProvider()
    {
        return array(
            'without ">"' => array('<?foo a < b ?>', '<?foo a < b ?>'),
            'markup' => array('<?a ><p>t</p>?>', '<?a &gt;<p&gt;t</p&gt;?>'),
            'php' => array('<?php echo $a->b ?>', '<?php echo $a-&gt;b ?>'),
            'unclosed' => array('<?a ><p>', '<?a &gt;<p&gt;?>'),
            'svg' => array('<svg><?a ><p></p>?></svg>', '<svg><?a &gt;<p&gt;</p&gt;?></svg>'),
            'math' => array('<math><mi><?a ><p>?></mi></math>', '<math><mi><?a &gt;<p&gt;?></mi></math>'),
        );
    }

    public function testRawProcessingInstructionsOption()
    {
        $html = '<?php echo $a->b ?>';
        $options = array('raw_processing_instructions' => true);

        $this->assertSame($html, $this->html5->saveHTML($this->html5->loadHTMLFragment($html), $options));

        $html5 = $this->getInstance($options);
        $this->assertSame($html, $html5->saveHTML($html5->loadHTMLFragment($html)));
    }

    /**
     * @dataProvider textElementProvider
     */
    public function testProcessingInstructionCannotCloseTextElement($name)
    {
        $dom = $this->html5->loadHTML('<!DOCTYPE html><html><body></body></html>');
        $element = $dom->createElement($name);
        $pi = $element->appendChild($dom->createProcessingInstruction('x', '</' . $name . ' a="'));

        $expected = '<?x &lt;/' . $name . ' a="?>';
        $this->assertSame($expected, $this->html5->saveHTML($pi));
    }

    public static function textElementProvider()
    {
        return array(array('title'), array('textarea'), array('TEXTAREA'), array('script'), array('style'));
    }

    /**
     * @dataProvider namespaceDeclarationProvider
     */
    public function testNamespaceDeclarations($xml, $expected)
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        $this->assertSame($expected, $this->html5->saveHTML($dom->documentElement));
    }

    public static function namespaceDeclarationProvider()
    {
        return array(
            'repeated default' => array('<div xmlns="urn:a"><p xmlns="urn:a">t</p></div>', '<div xmlns="urn:a"><p>t</p></div>'),
            'changed default' => array('<div xmlns="urn:a"><p xmlns="urn:b">t</p></div>', '<div xmlns="urn:a"><p xmlns="urn:b">t</p></div>'),
            'undeclared default' => array('<div xmlns="urn:a"><p xmlns="">t</p></div>', '<div xmlns="urn:a"><p xmlns="">t</p></div>'),
            'repeated prefix' => array('<div xmlns:a="urn:a"><p xmlns:a="urn:a">t</p></div>', '<div xmlns:a="urn:a"><p>t</p></div>'),
            'changed prefix' => array('<div xmlns:a="urn:a"><p xmlns:a="urn:b">t</p></div>', '<div xmlns:a="urn:a"><p xmlns:a="urn:b">t</p></div>'),
            'new prefix for a known URI' => array('<div xmlns:a="urn:a"><p xmlns:b="urn:a">t</p></div>', '<div xmlns:a="urn:a"><p xmlns:b="urn:a">t</p></div>'),
        );
    }

    public function testNamespaceDeclarationsUsedBelowTheRoot()
    {
        $dom = new \DOMDocument();
        $dom->loadXML('<a:r xmlns:a="urn:a" xmlns:b="urn:b"><a:c b:d="1"/></a:r>');

        $result = $this->html5->saveHTML($dom);

        // Declared once on the root element, not repeated on the child that uses them
        $this->assertSame(1, substr_count($result, 'xmlns:a="urn:a"'));
        $this->assertSame(1, substr_count($result, 'xmlns:b="urn:b"'));
    }

    public function testNamespaceLookupOnDeeplyNestedElementsIsNotQuadratic()
    {
        $dom = new \DOMDocument();
        $node = $dom;
        for ($i = 0; $i < 20000; ++$i) {
            $node = $node->appendChild($dom->createElement('b'));
        }

        $stream = fopen('php://temp', 'w');
        $rules = new OutputRules($stream, $this->html5->getOptions());
        $namespaceAttrs = $this->getProtectedMethod('namespaceAttrs');

        // Call it directly: serializing this deep recurses further than Xdebug allows
        $start = microtime(true);
        for (; $node instanceof \DOMElement; $node = $node->parentNode) {
            $namespaceAttrs->invoke($rules, $node);
        }

        $this->assertLessThan(1, microtime(true) - $start);
        $this->assertSame(0, ftell($stream));
        fclose($stream);
    }
}
