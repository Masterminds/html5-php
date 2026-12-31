# The Parser Model

The parser model here follows the model in section
[8.2.1](http://www.w3.org/TR/2012/CR-html5-20121217/syntax.html#parsing)
of the HTML5 specification, though we do not assume a networking layer.

     [ HTML string ]
           ||
      [ Scanner ]       // Breaks down the string into characters.
           ||
     [ Tokenizer ]      // Groups characters into tokens.
           ||
    [ EventHandler ]    // Receives a callback for each token.

## InputStream

Pass the HTML string directly to the scanner. The `InputStream` interface
has been deprecated since 2.4.

## Scanner

The [`Scanner`](Scanner.php) holds the input string in memory and lets the
tokenizer read it one character or several characters at a time.

## Tokenizer

The [`Tokenizer`](Tokenizer.php) recognizes tags, text, comments and other
tokens. As it reads the input, it calls methods such as `startTag()`,
`text()` and `endTag()` on the [`EventHandler`](EventHandler.php).
This is the SAX-like part of the parser.

## EventHandler and DOMTree

The high-level API uses [`DOMTreeBuilder`](DOMTreeBuilder.php) as its handler
to build a `DOMDocument` or `DOMDocumentFragment`. You can supply your own
handler to work with the tokens directly, without building a tree.

The handler sees the tags in the input. For example, if the HTML omits a
`</p>` tag, the tokenizer does not emit an `endTag('p')` call for it. Use the
tree builder when you need the resulting document structure.

## DOMDocument

PHP has a DOMDocument class built-in (technically, it's part of libxml.)
We use that, thus rendering the output of this process compatible with
SimpleXML, QueryPath, and many other XML/HTML processing tools.

For cases where the HTML5 is a fragment of a HTML5 document a
DOMDocumentFragment is returned instead. This is another built-in class.

## Counting links with an event handler

After installing `masterminds/html5` with Composer, run this example from
the directory containing `vendor/`. It counts `<a>` start tags with an
`href` attribute.

```php
<?php
require 'vendor/autoload.php';

use Masterminds\HTML5\Elements;
use Masterminds\HTML5\Parser\EventHandler;
use Masterminds\HTML5\Parser\Scanner;
use Masterminds\HTML5\Parser\Tokenizer;

class LinkCounter implements EventHandler
{
    public $count = 0;

    public function startTag($name, $attributes = array(), $selfClosing = false)
    {
        if ('a' === $name && isset($attributes['href'])) {
            ++$this->count;
        }

        return Elements::element($name);
    }

    // This example ignores the remaining events, including parse errors.
    public function doctype($name, $idType = 0, $id = null, $quirks = false) {}
    public function endTag($name) {}
    public function comment($cdata) {}
    public function text($cdata) {}
    public function eof() {}
    public function parseError($msg, $line, $col) {}
    public function cdata($data) {}
    public function processingInstruction($name, $data = null) {}
}

$html = '<script>const example = `<a href="/example">Example</a>`;</script>'
      . '<a href="/news">News</a><a href="/about">About</a>';

$handler = new LinkCounter();
$tokenizer = new Tokenizer(new Scanner($html), $handler);
$tokenizer->parse();

echo $handler->count, PHP_EOL; // 2
```

The example prints `2`. The return value of `startTag()` tells the tokenizer
how to read the text that follows. For `script`, `Elements::element($name)`
includes the `Elements::TEXT_RAW` flag, so the apparent link in the script
arrives as text. For `title` and `textarea`, the `Elements::TEXT_RCDATA` flag
also keeps markup as text but allows character references to be decoded.
