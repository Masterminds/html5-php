<?php
/**
 * @file
 * The rules for generating output in the serializer.
 *
 * These output rules are likely to generate output similar to the document that
 * was parsed. It is not intended to output exactly the document that was parsed.
 */

namespace Masterminds\HTML5\Serializer;

use Dom\Attr;
use Dom\CDATASection;
use Dom\CharacterData;
use Dom\Document;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Dom\XPath;
use Masterminds\HTML5;
use Masterminds\HTML5\Elements;
use Masterminds\HTML5\Parser\DOMTreeBuilder;

/**
 * Generate the output html5 based on element rules.
 */
class OutputRules implements RulesInterface
{
    const NAMESPACE_HTML = 'http://www.w3.org/1999/xhtml';

    const NAMESPACE_MATHML = 'http://www.w3.org/1998/Math/MathML';

    const NAMESPACE_SVG = 'http://www.w3.org/2000/svg';

    const NAMESPACE_XLINK = 'http://www.w3.org/1999/xlink';

    const NAMESPACE_XML = 'http://www.w3.org/XML/1998/namespace';

    const NAMESPACE_XMLNS = 'http://www.w3.org/2000/xmlns/';

    /**
     * Holds the HTML5 element names that causes a namespace switch.
     *
     * @var array
     */
    protected $implicitNamespaces = array(
        self::NAMESPACE_HTML,
        self::NAMESPACE_SVG,
        self::NAMESPACE_MATHML,
        self::NAMESPACE_XML,
        self::NAMESPACE_XMLNS,
    );

    const IM_IN_HTML = 1;

    const IM_IN_SVG = 2;

    const IM_IN_MATHML = 3;

    protected $traverser;

    protected $encode = false;

    protected $out;

    protected $outputMode;

    private $xpath;

    /**
     * The number of noscript elements around the node being written.
     */
    private $noscriptDepth = 0;

    protected $nonBooleanAttributes = array(
        /*
        array(
            'nodeNamespace'=>'http://www.w3.org/1999/xhtml',
            'attrNamespace'=>'http://www.w3.org/1999/xhtml',

            'nodeName'=>'img', 'nodeName'=>array('img', 'a'),
            'attrName'=>'alt', 'attrName'=>array('title', 'alt'),
        ),
        */
        array(
            'nodeNamespace' => 'http://www.w3.org/1999/xhtml',
            'attrName' => array('href',
                'hreflang',
                'http-equiv',
                'icon',
                'id',
                'keytype',
                'kind',
                'label',
                'lang',
                'language',
                'list',
                'maxlength',
                'media',
                'method',
                'name',
                'placeholder',
                'rel',
                'rows',
                'rowspan',
                'sandbox',
                'spellcheck',
                'scope',
                'seamless',
                'shape',
                'size',
                'sizes',
                'span',
                'src',
                'srcdoc',
                'srclang',
                'srcset',
                'start',
                'step',
                'style',
                'summary',
                'tabindex',
                'target',
                'title',
                'type',
                'value',
                'width',
                'border',
                'charset',
                'cite',
                'class',
                'code',
                'codebase',
                'color',
                'cols',
                'colspan',
                'content',
                'coords',
                'data',
                'datetime',
                'default',
                'dir',
                'dirname',
                'enctype',
                'for',
                'form',
                'formaction',
                'headers',
                'height',
                'accept',
                'accept-charset',
                'accesskey',
                'action',
                'align',
                'alt',
                'bgcolor',
            ),
        ),
        array(
            'nodeNamespace' => 'http://www.w3.org/1999/xhtml',
            'xpath' => 'starts-with(local-name(), \'data-\')',
        ),
    );

    const DOCTYPE = '<!DOCTYPE html>';

    public function __construct($output, $options = array())
    {
        if (isset($options['encode_entities'])) {
            $this->encode = $options['encode_entities'];
        }

        $this->outputMode = static::IM_IN_HTML;
        $this->out = $output;
    }

    public function addRule(array $rule)
    {
        $this->nonBooleanAttributes[] = $rule;
    }

    public function setTraverser(Traverser $traverser)
    {
        $this->traverser = $traverser;

        return $this;
    }

    public function unsetTraverser()
    {
        $this->traverser = null;

        return $this;
    }

    public function document($dom)
    {
        $this->doctype();
        if ($dom->documentElement) {
            foreach ($dom->childNodes as $node) {
                $this->traverser->node($node);
            }
            $this->nl();
        }
    }

    protected function doctype()
    {
        $this->wr(static::DOCTYPE);
        $this->nl();
    }

    /**
     * @param \DOMElement $ele
     */
    public function element($ele)
    {
        $name = $ele->tagName;

        // Per spec:
        // If the element has a declared namespace in the HTML, MathML or
        // SVG namespaces, we use the lname instead of the tagName.
        if ($this->traverser->isLocalElement($ele)) {
            $name = $ele->localName;
        }

        // If we are in SVG or MathML there is special handling.
        $previousMode = $this->outputMode;
        // Checked here to spare plain HTML elements the method call
        if (static::IM_IN_HTML !== $previousMode || 'svg' === $name || 'math' === $name || 'mglyph' === $name || 'malignmark' === $name) {
            $this->outputMode = $this->elementMode($ele, $name);
        }
        if ('svg' === $name) {
            $name = Elements::normalizeSvgElement($name);
        }

        $isNoscript = 0 === strcasecmp($ele->localName, 'noscript');

        $this->openTag($ele);
        // Counted after the opening tag, attrs() takes care of the ones of noscript itself.
        if ($isNoscript) {
            ++$this->noscriptDepth;
        }
        // The tag is already self-closed (`<svg />` or `<math />`) in `openTag` if there are no child nodes.
        $handledAsVoidTag = $this->outputMode !== static::IM_IN_HTML && !$ele->hasChildNodes();

        if (Elements::isA($name, Elements::TEXT_RAW) && $this->isHtmlContent($ele)) {
            foreach ($ele->childNodes as $child) {
                if ($child instanceof \DOMCharacterData || $child instanceof CharacterData) {
                    $this->wr($this->keepInNoscript($child->data));
                } elseif ($child instanceof \DOMElement || $child instanceof Element) {
                    $this->element($child);
                }
            }
        } else {
            $mode = $this->outputMode;
            if (static::IM_IN_HTML !== $mode && Elements::isHtmlIntegrationPoint(
                static::IM_IN_SVG === $mode, $name, $ele->hasAttribute('encoding') ? $ele->getAttribute('encoding') : null
            )) {
                $this->outputMode = static::IM_IN_HTML;
            }

            if ('template' === $ele->localName && $ele instanceof Element) {
                $this->templateContents($ele);
            }

            // The parser ignores the first newline in these elements, so write another one to keep the one in the content.
            if (static::IM_IN_HTML === $this->outputMode && Elements::isA($name, Elements::IGNORE_FIRST_NEWLINE)
                && ($ele->firstChild instanceof \DOMText || $ele->firstChild instanceof Text)
                && "\n" === substr($ele->firstChild->data, 0, 1)
            ) {
                $this->wr("\n");
            }

            // Handle children.
            if ($ele->hasChildNodes()) {
                $this->traverser->children($ele->childNodes);
            }

            $this->outputMode = $mode;
        }

        if ($isNoscript) {
            --$this->noscriptDepth;
        }

        // If not unary, add a closing tag.
        if (!$handledAsVoidTag && !Elements::isA($name, Elements::VOID_TAG)) {
            $this->closeTag($ele);
        }

        // Close out the SVG or MathML special handling.
        $this->outputMode = $previousMode;
    }

    /**
     * The output mode of an element, given the one of its parent.
     */
    private function elementMode($ele, string $name): int
    {
        if (static::IM_IN_HTML !== $this->outputMode) {
            return 'svg' === $name && $this->isElement($ele->parentNode) && 'annotation-xml' === $ele->parentNode->localName
                ? static::IM_IN_SVG : $this->outputMode;
        }

        if ('svg' === $name) {
            return static::IM_IN_SVG;
        }

        if ('math' === $name || (('mglyph' === $name || 'malignmark' === $name)
            && DOMTreeBuilder::NAMESPACE_MATHML === $ele->namespaceURI
            && $this->isElement($ele->parentNode) && Elements::isMathMlTextIntegrationPoint($ele->parentNode->localName))) {
            return static::IM_IN_MATHML;
        }

        return static::IM_IN_HTML;
    }

    /**
     * Whether a browser reads the content of an element as HTML, not as SVG or MathML. Only HTML elements have raw text.
     *
     * The output mode tells how a browser reads the output, the namespace covers
     * elements which are serialized without their ancestors.
     */
    private function isHtmlContent($ele): bool
    {
        return static::IM_IN_HTML === $this->outputMode
            && DOMTreeBuilder::NAMESPACE_SVG !== $ele->namespaceURI
            && DOMTreeBuilder::NAMESPACE_MATHML !== $ele->namespaceURI;
    }

    /**
     * Whether a CDATA section written in HTML mode has to be written as text.
     *
     * @param \DOMNode|Node|null $parent The parent of the section.
     */
    private function isCdataMarkup($parent): bool
    {
        if (!$this->isElement($parent)) {
            return true;
        }

        if ($this->isHtmlContent($parent)) {
            return !Elements::isA($parent->localName, Elements::TEXT_RAW);
        }

        // An SVG or MathML parent, the content of an integration point is still HTML
        return Elements::isHtmlIntegrationPoint(
            DOMTreeBuilder::NAMESPACE_SVG === $parent->namespaceURI,
            $parent->localName,
            $parent->hasAttribute('encoding') ? $parent->getAttribute('encoding') : null
        );
    }

    private function isElement($node): bool
    {
        return $node instanceof \DOMElement || $node instanceof Element;
    }

    /**
     * Write the contents of a \Dom\HTMLDocument template.
     *
     * PHP keeps them apart from the child nodes and only gives access to them as markup,
     * which is parsed again so that they are written by the same rules as everything else.
     */
    private function templateContents(Element $ele)
    {
        if (!$ele->ownerDocument instanceof HTMLDocument || !$this->isHtmlContent($ele)) {
            return;
        }

        $html = $ele->innerHTML;
        if ('' !== $html) {
            $html5 = new HTML5();
            $this->traverser->children($html5->loadHTMLFragment($html)->childNodes);
        }
    }

    /**
     * Write a text node.
     *
     * @param \DOMText $ele The text node to write.
     */
    public function text($ele)
    {
        if (isset($ele->parentNode) && isset($ele->parentNode->tagName) && Elements::isA($ele->parentNode->localName, Elements::TEXT_RAW) && $this->isHtmlContent($ele->parentNode)) {
            $this->wr($this->keepInNoscript($ele->data));

            return;
        }

        // FIXME: This probably needs some flags set.
        $this->wr($this->enc($ele->data));
    }

    public function cdata($ele)
    {
        // HTML content has no CDATA sections: browsers read one as a comment which ends at the first ">",
        // so the rest of it would be markup. Write the content as text then.
        if (static::IM_IN_HTML === $this->outputMode && false !== strpos($ele->data, '>') && $this->isCdataMarkup($ele->parentNode)) {
            $this->wr($this->enc($ele->data));

            return;
        }

        // This encodes CDATA.
        // saveXML() of the new DOM writes in the encoding of the document, while the output is UTF-8.
        $markup = $ele instanceof CDATASection
            ? '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $ele->data) . ']]>'
            : $ele->ownerDocument->saveXML($ele);

        $this->wr($this->keepInNoscript($markup));
    }

    public function comment($ele)
    {
        // These produce identical output.
        // $this->wr('<!--')->wr($ele->data)->wr('-->');
        // Except for the new DOM, where saveXML() writes in the encoding of the document.
        $markup = $ele instanceof CharacterData ? '<!--' . $ele->data . '-->' : $ele->ownerDocument->saveXML($ele);

        $this->wr($this->keepInNoscript($markup));
    }

    /**
     * Write an entity reference node.
     *
     * Such a node carries the entity name only: its nodeValue is null and its
     * textContent is empty, so it cannot go through text(). saveXML() gives
     * back the reference as it was written, which is what DOMDocument does.
     *
     * @param \DOMEntityReference $ele The entity reference to write.
     */
    public function entityReference($ele)
    {
        $this->wr($ele->ownerDocument->saveXML($ele));
    }

    public function processorInstruction($ele)
    {
        $this->wr('<?')
            ->wr($ele->target)
            ->wr(' ')
            ->wr($this->keepInNoscript($ele->data))
            ->wr('?>');
    }

    /**
     * Write the namespace attributes.
     *
     * @param \DOMNode $ele The element being written.
     */
    protected function namespaceAttrs($ele)
    {
        $isLegacyDocument = static::isLegacyDocument($ele);

        // Finding namespace in new \Dom\Document will cause error message:
        // DOMException: The namespace axis is not well-defined in the living DOM specification.
        // Use Dom\Element::getInScopeNamespaces() or Dom\Element::getDescendantNamespaces() instead.
        if ($isLegacyDocument) {
            // TODO: Fix the namespace attrs writing.
            if (!$this->xpath || $this->xpath->document !== $ele->ownerDocument) {
                $this->xpath = new \DOMXPath($ele->ownerDocument);
            }

            foreach ($this->xpath->query('namespace::*[not(.=../../namespace::*)]', $ele) as $nsNode) {
                if (!in_array($nsNode->nodeValue, $this->implicitNamespaces)) {
                    $val = $this->enc((string) $nsNode->nodeValue, true);
                    if ($this->noscriptDepth || 0 === strcasecmp($ele->localName, 'noscript')) {
                        $val = str_replace('<', '&lt;', $val);
                    }

                    $this->wr(' ')->wr($nsNode->nodeName)->wr('="')->wr($val)->wr('"');
                }
            }
        }
    }

    /**
     * Write the opening tag.
     *
     * Tags for HTML, MathML, and SVG are in the local name. Otherwise, use the
     * qualified name (8.3).
     *
     * @param \DOMNode $ele The element being written.
     */
    protected function openTag($ele)
    {
        $this->wr('<')->wr($this->traverser->isLocalElement($ele) ? $ele->localName : $ele->tagName);

        $this->attrs($ele);
        $this->namespaceAttrs($ele);

        if ($this->outputMode == static::IM_IN_HTML) {
            $this->wr('>');
        }         // If we are not in html mode we are in SVG, MathML, or XML embedded content.
        else {
            if ($ele->hasChildNodes()) {
                $this->wr('>');
            }             // If there are no children this is self closing.
            else {
                $this->wr(' />');
            }
        }
    }

    protected function attrs($ele)
    {
        // FIXME: Needs support for xml, xmlns, xlink, and namespaced elements.
        if (!$ele->hasAttributes()) {
            return $this;
        }

        // TODO: Currently, this always writes name="value", and does not do
        // value-less attributes.
        $map = $ele->attributes;
        $inNoscript = $this->noscriptDepth || 0 === strcasecmp($ele->localName, 'noscript');
        $len = $map->length;
        for ($i = 0; $i < $len; ++$i) {
            $node = $map->item($i);
            $val = $this->enc($node->value, true);
            if ($inNoscript) {
                $val = str_replace('<', '&lt;', $val);
            }

            // XXX: The spec says that we need to ensure that anything in
            // the XML, XMLNS, or XLink NS's should use the canonical
            // prefix. It seems that DOM does this for us already, but there
            // may be exceptions.
            $name = $node->nodeName;

            // Special handling for attributes in SVG and MathML.
            // Using if/elseif instead of switch because it's faster in PHP.
            if ($this->outputMode == static::IM_IN_SVG) {
                $name = Elements::normalizeSvgAttribute($name);
            } elseif ($this->outputMode == static::IM_IN_MATHML) {
                $name = Elements::normalizeMathMlAttribute($name);
            }

            $this->wr(' ')->wr($name);

            // nonBooleanAttribute() keeps its \DOMAttr signature for the classes overriding it.
            if ((isset($val) && '' !== $val)
                || ($node instanceof Attr ? $this->matchesNonBooleanRule($node) : $this->nonBooleanAttribute($node))
            ) {
                $this->wr('="')->wr($val)->wr('"');
            }
        }
    }

    protected function nonBooleanAttribute(\DOMAttr $attr)
    {
        return $this->matchesNonBooleanRule($attr);
    }

    /**
     * @param \DOMAttr|Attr $attr
     */
    private function matchesNonBooleanRule($attr): bool
    {
        $ele = $attr->ownerElement;
        foreach ($this->nonBooleanAttributes as $rule) {
            if (isset($rule['nodeNamespace']) && $rule['nodeNamespace'] !== $ele->namespaceURI) {
                continue;
            }
            if (isset($rule['attNamespace']) && $rule['attNamespace'] !== $attr->namespaceURI) {
                continue;
            }
            if (isset($rule['nodeName']) && !is_array($rule['nodeName']) && $rule['nodeName'] !== $ele->localName) {
                continue;
            }
            if (isset($rule['nodeName']) && is_array($rule['nodeName']) && !in_array($ele->localName, $rule['nodeName'], true)) {
                continue;
            }
            if (isset($rule['attrName']) && !is_array($rule['attrName']) && $rule['attrName'] !== $attr->localName) {
                continue;
            }
            if (isset($rule['attrName']) && is_array($rule['attrName']) && !in_array($attr->localName, $rule['attrName'], true)) {
                continue;
            }
            if (isset($rule['xpath'])) {
                $xp = $this->getXPath($attr);
                if (isset($rule['prefixes'])) {
                    foreach ($rule['prefixes'] as $nsPrefix => $ns) {
                        $xp->registerNamespace($nsPrefix, $ns);
                    }
                }
                if (!$xp->evaluate($rule['xpath'], $attr)) {
                    continue;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * @param Node|\DOMNode $node
     *
     * @return XPath|\DOMXPath
     */
    private function getXPath($node)
    {
        if (!$this->xpath || $this->xpath->document !== $node->ownerDocument) {
            $this->xpath = static::isLegacyDocument($node)
                ? new \DOMXPath($node->ownerDocument)
                : new XPath($node->ownerDocument);
        }

        return $this->xpath;
    }

    /**
     * Write the closing tag.
     *
     * Tags for HTML, MathML, and SVG are in the local name. Otherwise, use the
     * qualified name (8.3).
     *
     * @param Node|\DOMNode $ele The element being written.
     */
    protected function closeTag($ele)
    {
        if ($this->outputMode == static::IM_IN_HTML || $ele->hasChildNodes()) {
            $this->wr('</')->wr($this->traverser->isLocalElement($ele) ? $ele->localName : $ele->tagName)->wr('>');
        }
    }

    /**
     * Stop content that is written unescaped from closing a surrounding noscript.
     *
     * With scripting enabled, a browser reads noscript as raw text: it ends at the first "</noscript".
     */
    private function keepInNoscript(string $data): string
    {
        if (!$this->noscriptDepth) {
            return $data;
        }

        return preg_replace('~</(?=noscript)~i', '<\\/', $data);
    }

    /**
     * Write to the output.
     *
     * @param string $text The string to put into the output
     *
     * @return $this
     */
    protected function wr($text)
    {
        fwrite($this->out, (string) $text);

        return $this;
    }

    /**
     * Write a new line character.
     *
     * @return $this
     */
    protected function nl()
    {
        fwrite($this->out, PHP_EOL);

        return $this;
    }

    /**
     * Encode text.
     *
     * When encode is set to false, the default value, the text passed in is
     * escaped per section 8.3 of the html5 spec. For details on how text is
     * escaped see the escape() method.
     *
     * When encoding is set to true the text is converted to named character
     * references where appropriate. Section 8.1.4 Character references of the
     * html5 spec refers to using named character references. This is useful for
     * characters that can't otherwise legally be used in the text.
     *
     * The named character references are listed in section 8.5.
     *
     * @see http://www.w3.org/TR/2013/CR-html5-20130806/syntax.html#named-character-references True encoding will turn all named character references into their entities.
     *      This includes such characters as +.# and many other common ones. By default
     *      encoding here will just escape &'<>".
     *
     * @param string $text      Text to encode.
     * @param bool   $attribute True if we are encoding an attribute, false otherwise.
     *
     * @return string The encoded text.
     */
    protected function enc($text, $attribute = false)
    {
        // Escape the text rather than convert to named character references.
        if (!$this->encode) {
            return $this->escape($text, $attribute);
        }

        return htmlentities($text, ENT_HTML5 | ENT_SUBSTITUTE | ENT_QUOTES, 'UTF-8', false);
    }

    /**
     * Escape test.
     *
     * According to the html5 spec section 8.3 Serializing HTML fragments, text
     * within tags that are not style, script, xmp, iframe, noembed, and noframes
     * need to be properly escaped.
     *
     * The & should be converted to &amp;, no breaking space unicode characters
     * converted to &nbsp;, when in attribute mode the " should be converted to
     * &quot;, and when not in attribute mode the < and > should be converted to
     * &lt; and &gt;.
     *
     * @see http://www.w3.org/TR/2013/CR-html5-20130806/syntax.html#escapingString
     *
     * @param string $text      Text to escape.
     * @param bool   $attribute True if we are escaping an attrubute, false otherwise.
     */
    protected function escape($text, $attribute = false)
    {
        // Not using htmlspecialchars because, while it does escaping, it doesn't
        // match the requirements of section 8.5. For example, it doesn't handle
        // non-breaking spaces.
        if ($attribute) {
            $replace = array(
                '"' => '&quot;',
                '&' => '&amp;',
                "\xc2\xa0" => '&nbsp;',
            );
        } else {
            $replace = array(
                '<' => '&lt;',
                '>' => '&gt;',
                '&' => '&amp;',
                "\xc2\xa0" => '&nbsp;',
            );
        }

        return strtr($text, $replace);
    }

    /**
     * @param Node|\DOMNode $node
     *
     * @return  bool
     */
    protected static function isLegacyDocument($node)
    {
        if ($node instanceof Document) {
            return false;
        }

        if ($node instanceof \DOMDocument) {
            return true;
        }

        return $node->ownerDocument instanceof \DOMDocument;
    }
}
